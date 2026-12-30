<?php

namespace Tests\Feature;

use App\Filament\Pages\MetaAdsAiAssistant;
use App\Filament\Resources\Offers\Pages\EditOffer;
use App\Jobs\GenerateAdRecommendationsJob;
use App\Jobs\GenerateLandingPageJob;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\MetaAdAccount;
use App\Models\MetaAdProposal;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\Ai\AiUsage;
use App\Services\CompanyContext;
use App\Services\Crm\AiSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Landing pages and ad recommendations are written by queued jobs that tell the person who asked. */
class BackgroundAiGenerationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Queue Co', 'slug' => 'queue-co', 'invoice_prefix' => 'QCO',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->admin->companies()->attach($this->company, ['role' => 'super_admin', 'is_default' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);

        foreach ([AiSettingsService::TOOL_LANDING_PAGE, AiSettingsService::TOOL_AD_ASSISTANT] as $tool) {
            app(AiSettingsService::class)->save($this->company, $tool, [
                'enabled' => true, 'provider' => 'anthropic', 'model' => 'claude-test', 'api_key' => 'test-key',
                'confidence_threshold' => 0.75, 'max_consecutive_ai_replies' => 3,
            ]);
            $this->company->refresh();
        }

        $this->product = Product::query()->create([
            'name' => 'Winter Jacket', 'sku' => 'BG-JACKET-1', 'price' => 2000, 'sale_price' => 1800,
            'cost_price' => 900, 'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0,
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE, 'image' => 'products/jacket.jpg',
        ]);
    }

    private function offer(): Offer
    {
        $offer = Offer::query()->create([
            'company_id' => $this->company->getKey(), 'type' => Offer::TYPE_SINGLE, 'title' => 'Jacket Deal',
            'status' => Offer::STATUS_DRAFT, 'price_mode' => Offer::PRICE_MODE_AUTO_SUM,
        ]);
        OfferItem::query()->create([
            'company_id' => $this->company->getKey(), 'offer_id' => $offer->getKey(),
            'product_id' => $this->product->getKey(), 'quantity' => 1,
        ]);

        return $offer;
    }

    private function account(): MetaAdAccount
    {
        return MetaAdAccount::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Main', 'currency' => 'BDT', 'is_active' => true,
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'x', 'ad_account_id' => '1'],
            'ai_daily_budget_min' => 50, 'ai_daily_budget_max' => 200, 'ai_max_duration_days' => 14,
        ]);
    }

    private function fakePage(string $headline = 'শীতের অফার'): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode([['id' => 'b1', 'type' => 'hero', 'data' => ['headline' => $headline]]], JSON_UNESCAPED_UNICODE)]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 20],
        ], 200)]);
    }

    public function test_the_landing_page_button_queues_one_job_and_calls_no_ai(): void
    {
        Queue::fake();
        Http::fake();
        $offer = $this->offer();

        Livewire::test(EditOffer::class, ['record' => $offer->getKey()])
            ->callAction('generateLandingPage')
            ->callAction('generateLandingPage')
            ->assertNotified(__('Already working on it'));

        Queue::assertPushed(GenerateLandingPageJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_the_job_saves_the_page_tells_the_requester_and_can_run_again(): void
    {
        Notification::fake();
        $this->fakePage();
        $offer = $this->offer();

        GenerateLandingPageJob::start($offer, $this->admin->getKey());

        $this->assertSame('শীতের অফার', $offer->fresh()->blocks[0]['data']['headline']);
        Notification::assertSentTo($this->admin, BusinessAlert::class);
        $this->assertFalse(Cache::has(GenerateLandingPageJob::runningKey($offer->getKey())));
        $this->assertSame($this->admin->getKey(), AiUsageLog::query()->where('feature', AiUsage::LANDING_PAGE)->sole()->user_id);
    }

    public function test_a_failed_page_says_why_and_frees_the_button(): void
    {
        Notification::fake();
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'sorry']], 'stop_reason' => 'end_turn'], 200)]);
        $offer = $this->offer();

        GenerateLandingPageJob::start($offer, $this->admin->getKey());

        Notification::assertSentTo($this->admin, BusinessAlert::class, function (BusinessAlert $alert): bool {
            $data = $alert->toDatabase($this->admin);

            return str_contains((string) ($data['body'] ?? ''), 'usable landing page content');
        });
        $this->assertFalse(Cache::has(GenerateLandingPageJob::runningKey($offer->getKey())));
    }

    public function test_saving_an_old_form_does_not_put_old_sections_over_the_new_ai_page(): void
    {
        Queue::fake();
        $offer = $this->offer();
        $page = Livewire::test(EditOffer::class, ['record' => $offer->getKey()]);

        // The queued job finishes while the form is still open.
        $offer->update(['blocks' => [['id' => 'ai', 'type' => 'hero', 'data' => ['headline' => 'AI page']]], 'is_ai_generated' => true, 'ai_generated_at' => now()]);

        $page->fillForm(['title' => 'Jacket Deal (edited)'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('The AI page arrived while you were editing'));

        $offer->refresh();
        $this->assertSame('Jacket Deal (edited)', $offer->title);
        $this->assertSame('AI page', $offer->blocks[0]['data']['headline']);
    }

    public function test_the_ad_assistant_button_queues_the_run_and_the_job_reports_the_drafts(): void
    {
        $account = $this->account();
        Queue::fake();

        Livewire::test(MetaAdsAiAssistant::class)
            ->callAction('generate')
            ->assertNotified(__('The AI is working on it'))
            ->assertActionDisabled('generate');

        Queue::assertPushed(GenerateAdRecommendationsJob::class, fn (GenerateAdRecommendationsJob $job): bool => $job->accountId === $account->getKey() && $job->userId === $this->admin->getKey());

        Notification::fake();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['content' => [['type' => 'tool_use', 'id' => 't1', 'name' => 'get_candidate_products', 'input' => (object) []]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])
            ->push(['content' => [['type' => 'tool_use', 'id' => 't2', 'name' => 'submit_recommendation', 'input' => ['recommended' => [
                'product_id' => $this->product->getKey(), 'headline' => 'Jacket', 'primary_text' => 'Warm', 'call_to_action' => 'SHOP_NOW',
                'daily_budget' => 100, 'duration_days' => 7, 'age_min' => 18, 'age_max' => 45, 'gender' => 'all', 'reasoning' => 'Sells.',
            ]]]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);

        app()->call([new GenerateAdRecommendationsJob($account->getKey(), $this->admin->getKey()), 'handle']);

        $this->assertSame(1, MetaAdProposal::query()->where('status', MetaAdProposal::STATUS_DRAFT)->count());
        Notification::assertSentTo($this->admin, BusinessAlert::class);
        $this->assertFalse(GenerateAdRecommendationsJob::running($account->getKey()));
    }
}
