<?php

namespace Tests\Feature;

use App\Jobs\GenerateImageJob;
use App\Jobs\RunWeeklyAdReviewJob;
use App\Models\Company;
use App\Models\GeneratedImage;
use App\Models\MetaAdAccount;
use App\Models\MetaAdProposal;
use App\Models\Product;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\CompanyContext;
use App\Services\ImageGeneration\ImageGovernanceService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The two scheduled AI helpers are off until an admin switches them on, and only ever make drafts. */
class AiAutomationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Auto Co', 'slug' => 'auto-co', 'invoice_prefix' => 'AUT',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->admin->companies()->attach($this->company, ['role' => 'super_admin', 'is_default' => true]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::query()->create($attributes + [
            'name' => 'Lamp', 'sku' => 'AUT-'.uniqid(), 'price' => 500, 'cost_price' => 200, 'stock' => 5, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    private function imageProvider(): void
    {
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'OpenAI', 'api_format' => 'openai', 'model' => 'gpt-image-2.5-flare', 'api_key' => 'sk-live', 'is_default' => true],
        ]);
        $this->company->refresh();
    }

    public function test_draft_pictures_are_off_until_switched_on(): void
    {
        $this->imageProvider();
        $this->product();
        Queue::fake();

        $this->artisan('ai:draft-product-images')->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertSame(0, GeneratedImage::query()->count());
    }

    public function test_a_few_products_without_a_photo_get_one_review_draft_each(): void
    {
        $this->imageProvider();
        app(ImageGovernanceService::class)->save($this->company, ['draft_missing_photos' => true, 'drafts_per_night' => 2]);
        $this->company->refresh();
        $first = $this->product();
        $this->product(['image' => 'products/has-photo.jpg']);
        $second = $this->product();
        $third = $this->product();
        Queue::fake();
        Notification::fake();

        $this->artisan('ai:draft-product-images')->assertSuccessful();

        $images = GeneratedImage::query()->orderBy('id')->get();
        $this->assertSame([$first->getKey(), $second->getKey()], $images->pluck('for_product_id')->all());
        $this->assertSame([GeneratedImage::REVIEW_PENDING, GeneratedImage::REVIEW_PENDING], $images->pluck('review_status')->all());
        $this->assertSame([null, null], $images->pluck('user_id')->all());
        Queue::assertPushed(GenerateImageJob::class, 2);
        Notification::assertSentTo($this->admin, BusinessAlert::class);

        // The next night goes on with the next product; a drafted one is not done again.
        $this->artisan('ai:draft-product-images')->assertSuccessful();
        $this->assertSame($third->getKey(), GeneratedImage::query()->latest('id')->first()->for_product_id);
        $this->assertSame(3, GeneratedImage::query()->count());
    }

    private function account(array $attributes = []): MetaAdAccount
    {
        return MetaAdAccount::query()->create($attributes + [
            'company_id' => $this->company->getKey(), 'name' => 'Main', 'currency' => 'BDT', 'is_active' => true,
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'EAAsecret', 'ad_account_id' => '1'],
        ]);
    }

    public function test_the_weekly_review_runs_only_for_accounts_that_switched_it_on(): void
    {
        $this->account();
        $on = $this->account(['name' => 'Weekly', 'ai_weekly_review' => true]);
        Queue::fake();

        $this->artisan('ads:weekly-review')->assertSuccessful();

        Queue::assertPushed(RunWeeklyAdReviewJob::class, 1);
        Queue::assertPushed(RunWeeklyAdReviewJob::class, fn (RunWeeklyAdReviewJob $job): bool => $job->accountId === $on->getKey());
    }

    public function test_the_weekly_review_reports_last_week_without_changing_the_saved_figures(): void
    {
        $account = $this->account(['ai_weekly_review' => true]);
        Notification::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [
            ['id' => '1', 'name' => 'A', 'insights' => ['data' => [['spend' => '120.50', 'clicks' => '40', 'actions' => [['action_type' => 'purchase', 'value' => '3']]]]]],
        ]], 200)]);

        app()->call([new RunWeeklyAdReviewJob($account->getKey()), 'handle']);

        Notification::assertSentTo($this->admin, BusinessAlert::class, function (BusinessAlert $alert): bool {
            $body = (string) ($alert->toDatabase($this->admin)['body'] ?? '');

            // No guardrails on this account, so no ideas: it says why, and still reports the week.
            return str_contains($body, '120.5') && str_contains($body, __('No new ideas: :reason', ['reason' => '']));
        });
        $this->assertSame(0, MetaAdProposal::query()->count());
        Http::assertSent(fn ($request): bool => str_contains(urldecode($request->url()), 'date_preset(last_7d)'));
    }
}
