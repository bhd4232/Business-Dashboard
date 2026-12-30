<?php

namespace Tests\Feature;

use App\Filament\Pages\AiUsage as AiUsagePage;
use App\Jobs\GenerateImageJob;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\CrmAiRun;
use App\Models\GeneratedImage;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\Ai\AiBudget;
use App\Services\Ai\AiBudgetExceeded;
use App\Services\Ai\AiUsage;
use App\Services\CompanyContext;
use App\Services\Crm\AiLlmClient;
use App\Services\Crm\AiRunService;
use App\Services\Crm\AiSettingsService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The AI usage log, its monthly budget and the Reports → AI usage page. */
class AiUsageTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Usage Co', 'slug' => 'usage-co', 'invoice_prefix' => 'USG',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->admin->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
    }

    private function budget(array $values): void
    {
        app(AiBudget::class)->save($this->company, [
            'monthly_budget_usd' => 0, 'block_over_budget' => false,
            'input_cost_per_million' => 1, 'output_cost_per_million' => 4,
            ...$values,
        ]);
        $this->company->refresh();
    }

    private function answer(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => 'Hello']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 1_000_000, 'output_tokens' => 500_000],
        ], 200)]);
    }

    private function client(): AiLlmClient
    {
        return (new AiLlmClient('anthropic', 'sk-secret-key', 'claude-sonnet-5-6'))
            ->logAs(AiUsage::PROMPT_ENHANCER, (int) $this->company->getKey());
    }

    private function spend(float $cost, string $feature = AiUsage::IMAGE): void
    {
        app(AiUsage::class)->record((int) $this->company->getKey(), $feature, ['status' => AiUsage::OK, 'cost_usd' => $cost]);
    }

    public function test_a_logged_call_keeps_its_tokens_and_an_estimated_cost(): void
    {
        $this->budget([]);
        $this->answer();

        $this->client()->chat('system', [['role' => 'user', 'content' => 'hi']], []);

        $row = AiUsageLog::query()->sole();
        $this->assertSame(AiUsage::OK, $row->status);
        $this->assertSame(AiUsage::PROMPT_ENHANCER, $row->feature);
        $this->assertSame('claude-sonnet-5-6', $row->model);
        $this->assertSame('api.anthropic.com', $row->provider);
        $this->assertSame(1_000_000, $row->input_tokens);
        $this->assertSame(500_000, $row->output_tokens);
        // 1 M input at $1 and 0.5 M output at $4.
        $this->assertEqualsWithDelta(3.0, (float) $row->cost_usd, 0.000001);
    }

    public function test_a_failed_call_is_logged_without_the_key(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'bad key sk-secret-key']], 401)]);

        try {
            $this->client()->chat('system', [['role' => 'user', 'content' => 'hi']], []);
            $this->fail('The provider error was swallowed.');
        } catch (\Throwable) {
            // expected: the caller still sees the error
        }

        $row = AiUsageLog::query()->sole();
        $this->assertSame(AiUsage::FAILED, $row->status);
        $this->assertStringNotContainsString('sk-secret-key', (string) $row->error);
        $this->assertNull($row->cost_usd);
    }

    public function test_a_used_up_budget_stops_the_call_before_it_is_made(): void
    {
        $this->budget(['monthly_budget_usd' => 5, 'block_over_budget' => true]);
        $this->spend(5);
        $this->answer();

        try {
            $this->client()->chat('system', [['role' => 'user', 'content' => 'hi']], []);
            $this->fail('A call was made over the budget.');
        } catch (AiBudgetExceeded $exception) {
            $this->assertStringContainsString('budget', $exception->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame(1, AiUsageLog::query()->where('status', AiUsage::BLOCKED)->count());
    }

    public function test_without_blocking_a_used_up_budget_only_warns(): void
    {
        $this->budget(['monthly_budget_usd' => 5]);
        $this->spend(6);
        $this->answer();

        $this->client()->chat('system', [['role' => 'user', 'content' => 'hi']], []);

        Http::assertSentCount(1);
    }

    public function test_last_months_cost_does_not_count_against_this_month(): void
    {
        $this->budget(['monthly_budget_usd' => 5, 'block_over_budget' => true]);
        $this->travelTo(now()->subMonthNoOverflow()->startOfMonth()->addDay(), fn () => $this->spend(50));

        $this->assertSame(0.0, app(AiBudget::class)->spent((int) $this->company->getKey()));
        $this->assertFalse(app(AiBudget::class)->blocks((int) $this->company->getKey()));
    }

    public function test_super_admins_are_told_once_at_80_and_once_at_100_percent(): void
    {
        $this->budget(['monthly_budget_usd' => 10]);
        Notification::fake();

        $this->spend(7);
        Notification::assertNothingSent();

        $this->spend(1);
        $this->spend(0.5);
        Notification::assertSentToTimes($this->admin, BusinessAlert::class, 1);

        $this->spend(2);
        $this->spend(3);
        Notification::assertSentToTimes($this->admin, BusinessAlert::class, 2);
    }

    public function test_the_auto_reply_run_is_budget_blocked_when_the_month_is_used_up(): void
    {
        $this->budget(['monthly_budget_usd' => 1, 'block_over_budget' => true]);
        $this->spend(1);
        $conversation = Conversation::query()->create(['provider' => 'messenger', 'external_contact_id' => 'psid-budget', 'status' => 'open']);
        $settings = app(AiSettingsService::class)->all($this->company, AiSettingsService::TOOL_MESSAGING);

        $run = app(AiRunService::class)->start($conversation, null, $settings);

        $this->assertSame('budget_blocked', $run->status);
        $this->assertSame(1, AiUsageLog::query()->where('feature', AiUsage::MESSAGING)->where('status', AiUsage::BLOCKED)->count());
        $this->assertSame(1, CrmAiRun::query()->count());
    }

    public function test_an_image_job_is_logged_with_the_profiles_price_and_stopped_by_the_budget(): void
    {
        Storage::fake('public');
        Notification::fake();
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'OpenAI', 'api_format' => 'openai', 'model' => 'gpt-image-2.5-flare', 'api_key' => 'sk-live', 'cost_per_image' => 0.05, 'is_default' => true],
        ]);
        $this->company->refresh();
        $profile = app(ImageProviderSettingsService::class)->list($this->company)[0]['id'];
        $image = imagecreatetruecolor(16, 16);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);
        $row = fn (): GeneratedImage => GeneratedImage::query()->create([
            'user_id' => $this->admin->getKey(), 'tool' => GeneratedImage::TOOL_IMAGE_GENERATION, 'context' => 'product_photo',
            'prompt' => 'a bottle', 'provider_profile_id' => $profile, 'aspect_ratio' => '1:1',
            'variations_requested' => 1, 'status' => GeneratedImage::STATUS_QUEUED,
        ]);

        app()->call([new GenerateImageJob($row()->getKey()), 'handle']);
        app(CompanyContext::class)->set($this->company);

        $log = AiUsageLog::query()->where('feature', AiUsage::IMAGE)->sole();
        $this->assertSame(AiUsage::OK, $log->status);
        $this->assertSame(1, $log->units);
        $this->assertEqualsWithDelta(0.05, (float) $log->cost_usd, 0.000001);
        $this->assertSame($this->admin->getKey(), $log->user_id);

        $this->budget(['monthly_budget_usd' => 0.04, 'block_over_budget' => true]);
        $blocked = $row();
        app()->call([new GenerateImageJob($blocked->getKey()), 'handle']);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(GeneratedImage::STATUS_FAILED, $blocked->fresh()->status);
        $this->assertStringContainsString('budget', (string) $blocked->fresh()->error_message);
        Http::assertSentCount(1);
    }

    public function test_the_page_shows_this_companys_calls_and_a_super_admin_sets_the_budget(): void
    {
        $this->actingAs($this->admin);
        $this->spend(0.25);
        $other = Company::query()->create([
            'name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->within($other, fn () => app(AiUsage::class)->record((int) $other->getKey(), AiUsage::VIDEO, ['status' => AiUsage::OK, 'cost_usd' => 9]));

        Livewire::test(AiUsagePage::class)
            ->assertCanSeeTableRecords(AiUsageLog::query()->get())
            ->assertCountTableRecords(1)
            ->callAction('budget', data: [
                'monthly_budget_usd' => 20,
                'block_over_budget' => true,
                'input_cost_per_million' => 1,
                'output_cost_per_million' => 4,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(20.0, app(AiBudget::class)->settings($this->company->refresh())['monthly_budget_usd']);
    }

    public function test_a_budget_needs_token_prices_and_only_a_super_admin_sets_it(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AiUsagePage::class)
            ->callAction('budget', data: ['monthly_budget_usd' => 20, 'input_cost_per_million' => null, 'output_cost_per_million' => null])
            ->assertHasActionErrors(['input_cost_per_million', 'output_cost_per_million']);

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $manager->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'manager', 'is_default' => true]]);
        $this->actingAs($manager);

        if ($manager->canAccessReports()) {
            Livewire::test(AiUsagePage::class)->assertActionHidden('budget');
        } else {
            $this->assertFalse(AiUsagePage::canAccess());
        }
    }
}
