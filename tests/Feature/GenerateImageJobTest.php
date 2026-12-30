<?php

namespace Tests\Feature;

use App\Jobs\GenerateImageJob;
use App\Models\Company;
use App\Models\GeneratedImage;
use App\Models\Media;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerateImageJobTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->company = Company::query()->create([
            'name' => 'Gen Co',
            'slug' => 'gen-co-'.uniqid(),
            'invoice_prefix' => 'GEN'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->user->companies()->syncWithoutDetaching([
            $this->company->getKey() => ['role' => 'manager', 'is_default' => true],
        ]);
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor($w = 40, $w);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 120, 40));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function configureOpenAiProfile(float $costPerImage = 0, string $model = 'gpt-image-2.5-flare'): string
    {
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'OpenAI', 'api_format' => 'openai', 'model' => $model, 'api_key' => 'sk-live', 'cost_per_image' => $costPerImage, 'is_default' => true],
        ]);

        return app(ImageProviderSettingsService::class)->list($this->company)[0]['id'];
    }

    private function queueRow(array $overrides = []): GeneratedImage
    {
        return GeneratedImage::query()->create(array_merge([
            'user_id' => $this->user->getKey(),
            'tool' => GeneratedImage::TOOL_IMAGE_GENERATION,
            'context' => 'product_photo',
            'prompt' => 'a matte black bottle',
            'provider_profile_id' => 'missing',
            'aspect_ratio' => '1:1',
            'variations_requested' => 2,
            'status' => GeneratedImage::STATUS_QUEUED,
        ], $overrides));
    }

    private function runJob(GeneratedImage $row, ?float $strength = null): void
    {
        app()->call([new GenerateImageJob($row->getKey(), $strength), 'handle']);
    }

    private function configureStabilityProfile(): string
    {
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'Stability', 'api_format' => 'stability', 'model' => 'sd3.5-medium', 'api_key' => 'stab-live', 'is_default' => true],
        ]);

        return app(ImageProviderSettingsService::class)->list($this->company)[0]['id'];
    }

    private function storeReference(): string
    {
        return app(CompanyStorageService::class)->putPublic($this->company, 'ai-generated-images', 'source.webp', $this->pngBytes());
    }

    public function test_a_successful_run_stores_optimized_webp_and_registers_it_in_the_media_hub(): void
    {
        Notification::fake();
        $png = $this->pngBytes();
        Http::fake(['api.openai.com/*' => Http::response([
            'data' => [
                ['b64_json' => base64_encode($png)],
                ['b64_json' => base64_encode($png)],
            ],
            'usage' => ['total_tokens' => 11],
        ], 200)]);

        $row = $this->queueRow(['provider_profile_id' => $this->configureOpenAiProfile()]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $row->refresh();

        $this->assertSame(GeneratedImage::STATUS_COMPLETED, $row->status);
        $this->assertCount(2, $row->output_paths);
        $this->assertNotNull($row->generated_at);
        $this->assertSame('OpenAI', $row->provider_label);
        $this->assertSame(11, data_get($row->provider_response, 'usage.total_tokens'));

        foreach ($row->output_paths as $path) {
            $this->assertStringEndsWith('.webp', $path);
            Storage::disk('public')->assertExists($path);
        }

        // Each output is also a Media Hub row for this company.
        $this->assertSame(2, Media::withoutGlobalScopes()->where('company_id', $this->company->getKey())->count());

        Notification::assertSentTo($this->user, BusinessAlert::class);
    }

    public function test_it_stamps_the_estimated_cost_from_the_provider_profile(): void
    {
        Notification::fake();
        $png = $this->pngBytes();
        Http::fake(['api.openai.com/*' => Http::response([
            'data' => [['b64_json' => base64_encode($png)], ['b64_json' => base64_encode($png)]],
        ], 200)]);

        $row = $this->queueRow(['provider_profile_id' => $this->configureOpenAiProfile(costPerImage: 0.04)]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);

        // 2 images produced × 0.04
        $this->assertEqualsWithDelta(0.08, (float) $row->fresh()->estimated_cost, 0.0001);
    }

    public function test_an_image_to_image_run_sends_the_reference_to_the_edits_endpoint(): void
    {
        Notification::fake();
        $png = $this->pngBytes();
        Http::fake(['api.openai.com/v1/images/edits' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        $row = $this->queueRow([
            'provider_profile_id' => $this->configureOpenAiProfile(),
            'operation' => GeneratedImage::OPERATION_IMAGE_TO_IMAGE,
            'prompt' => 'make it a night scene',
            'reference_image_path' => $this->storeReference(),
            'variations_requested' => 1,
        ]);

        $this->runJob($row, strength: 0.4);

        app(CompanyContext::class)->set($this->company);
        $row->refresh();

        $this->assertSame(GeneratedImage::STATUS_COMPLETED, $row->status);
        $this->assertCount(1, $row->output_paths);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/v1/images/edits'));
    }

    public function test_a_background_removal_run_produces_one_image(): void
    {
        Notification::fake();
        // A cut-out: the left half is see-through, as the provider returns it.
        $image = imagecreatetruecolor(16, 16);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 8, 0, 15, 15, imagecolorallocatealpha($image, 200, 10, 10, 0));
        ob_start();
        imagepng($image);
        $cutOut = (string) ob_get_clean();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($cutOut)]]], 200)]);

        $row = $this->queueRow([
            'provider_profile_id' => $this->configureOpenAiProfile(model: 'gpt-image-2.6-flare'),
            'operation' => GeneratedImage::OPERATION_BACKGROUND_REMOVAL,
            'prompt' => '',
            'reference_image_path' => $this->storeReference(),
            'variations_requested' => 4,
        ]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $row->refresh();

        $this->assertSame(GeneratedImage::STATUS_COMPLETED, $row->status);
        $this->assertCount(1, $row->output_paths);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/v1/images/edits')
            && collect($request->data())->contains(fn ($part) => ($part['name'] ?? null) === 'background' && $part['contents'] === 'transparent'));

        // Stored as WebP with the see-through part kept.
        $stored = imagecreatefromstring((string) app(CompanyStorageService::class)->readPublic($row->output_paths[0], $this->company));
        $this->assertSame(127, (imagecolorat($stored, 2, 8) >> 24) & 0x7F);
    }

    public function test_a_switched_off_provider_fails_with_the_reason_and_sends_nothing(): void
    {
        Notification::fake();
        Http::fake();

        $row = $this->queueRow(['provider_profile_id' => $this->configureStabilityProfile()]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->fresh()->status);
        $this->assertStringContainsString('Stability AI switched off', (string) $row->fresh()->error_message);
        Http::assertNothingSent();
    }

    public function test_a_derived_run_fails_when_the_reference_image_is_missing(): void
    {
        Notification::fake();
        Http::fake();

        $row = $this->queueRow([
            'provider_profile_id' => $this->configureOpenAiProfile(model: 'gpt-image-2.6-flare'),
            'operation' => GeneratedImage::OPERATION_BACKGROUND_REMOVAL,
            'reference_image_path' => 'companies/'.$this->company->storage_key.'/public/ai-generated-images/gone.webp',
        ]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->fresh()->status);
        $this->assertStringContainsString('source image', (string) $row->fresh()->error_message);
        Http::assertNothingSent();
    }

    public function test_a_derived_run_fails_when_the_provider_cannot_do_the_operation(): void
    {
        Notification::fake();
        Http::fake();

        $row = $this->queueRow([
            'provider_profile_id' => $this->configureOpenAiProfile(),
            'operation' => GeneratedImage::OPERATION_BACKGROUND_REMOVAL,
            'reference_image_path' => $this->storeReference(),
        ]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->fresh()->status);
        $this->assertStringContainsString('cannot do', (string) $row->fresh()->error_message);
        Http::assertNothingSent();
    }

    public function test_a_provider_error_marks_the_row_failed_with_the_reason(): void
    {
        Notification::fake();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'billing hard limit reached']], 429)]);

        $row = $this->queueRow(['provider_profile_id' => $this->configureOpenAiProfile()]);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $row->refresh();

        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->status);
        $this->assertStringContainsString('billing hard limit reached', (string) $row->error_message);
        $this->assertNull($row->output_paths);
        $this->assertSame(0, Media::withoutGlobalScopes()->where('company_id', $this->company->getKey())->count());

        Notification::assertSentTo($this->user, BusinessAlert::class);
    }

    public function test_a_deleted_provider_profile_fails_cleanly(): void
    {
        Notification::fake();
        Http::fake();

        $row = $this->queueRow(['provider_profile_id' => 'does-not-exist']);

        $this->runJob($row);

        app(CompanyContext::class)->set($this->company);
        $row->refresh();

        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->status);
        $this->assertStringContainsString('no longer exists', (string) $row->error_message);
        Http::assertNothingSent();
    }

    public function test_the_job_clears_company_context_afterwards(): void
    {
        Notification::fake();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($this->pngBytes())]]], 200)]);

        $row = $this->queueRow(['provider_profile_id' => $this->configureOpenAiProfile(), 'variations_requested' => 1]);
        $this->runJob($row);

        $this->assertFalse(app(CompanyContext::class)->hasCompany());
    }

    public function test_a_stopped_worker_marks_the_row_failed_instead_of_leaving_it_processing(): void
    {
        Notification::fake();

        $row = $this->queueRow(['provider_profile_id' => $this->configureOpenAiProfile(), 'status' => GeneratedImage::STATUS_PROCESSING]);

        (new GenerateImageJob($row->getKey()))->failed(new \RuntimeException('timed out'));

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(GeneratedImage::STATUS_FAILED, $row->fresh()->status);
        $this->assertStringContainsString('took too long', (string) $row->fresh()->error_message);
    }

    /** A worker has no session: the job writes in the language of whoever asked. */
    public function test_the_job_writes_in_the_requesters_language(): void
    {
        Notification::fake();

        app()->setLocale('bn');
        $row = $this->queueRow(['provider_profile_id' => 'missing']);
        $job = new GenerateImageJob($row->getKey());
        app()->setLocale('en');

        app()->call([$job, 'handle']);

        $this->assertSame('en', app()->getLocale());
        app(CompanyContext::class)->set($this->company);
        $this->assertStringContainsString('প্রোভাইডার', (string) $row->fresh()->error_message);
        Notification::assertSentTo($this->user, BusinessAlert::class, fn (BusinessAlert $alert): bool => str_contains(json_encode($alert->toDatabase($this->user), JSON_UNESCAPED_UNICODE), 'ছবি তৈরি ব্যর্থ হয়েছে'));
    }
}
