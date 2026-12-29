<?php

namespace Tests\Feature;

use App\Filament\Pages\CreateMetaAdCampaign;
use App\Filament\Resources\AiContentDrafts\Pages\ListAiContentDrafts;
use App\Filament\Resources\AiContentDrafts\Pages\TrashedAiContentDrafts;
use App\Jobs\GenerateImageJob;
use App\Models\AiContentDraft;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\GeneratedImage;
use App\Models\MetaAdAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\AiUsage;
use App\Services\Ai\AiWritingStyle;
use App\Services\CompanyContext;
use App\Services\Crm\AiSettingsService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Content Creation: AI drafts, one person-approved step at a time, then a picture and a paused ad. */
class ContentCreationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Copy Co', 'slug' => 'copy-co', 'invoice_prefix' => 'CPY',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->admin->companies()->attach($this->company, ['role' => 'super_admin', 'is_default' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->product = Product::query()->create([
            'name' => 'Winter Jacket', 'sku' => 'CPY-1', 'price' => 2000, 'sale_price' => 1800, 'cost_price' => 900,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE, 'description' => '<p>Warm and light.</p>', 'image' => 'products/jacket.jpg',
        ]);
    }

    private function switchOnWriting(): void
    {
        app(AiSettingsService::class)->save($this->company, AiSettingsService::TOOL_CONTENT, [
            'enabled' => true, 'provider' => 'anthropic', 'model' => 'claude-test', 'api_key' => 'test-key',
        ]);
        $this->company->refresh();
    }

    private function fakeWriter(array $drafts): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode($drafts, JSON_UNESCAPED_UNICODE)]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 50, 'output_tokens' => 80],
        ], 200)]);
    }

    private function draft(array $attributes = []): AiContentDraft
    {
        return AiContentDraft::query()->create($attributes + [
            'company_id' => $this->company->getKey(), 'user_id' => $this->admin->getKey(), 'product_id' => $this->product->getKey(),
            'type' => AiContentDraft::TYPE_CAPTION, 'language' => 'bn', 'content' => 'শীতের অফার',
        ]);
    }

    public function test_drafts_are_written_from_the_real_product_and_saved_unapproved(): void
    {
        $this->switchOnWriting();
        app(AiWritingStyle::class)->save($this->company, 'en', 'Friendly and short.');
        $this->fakeWriter([['headline' => '', 'text' => 'First'], ['headline' => '', 'text' => 'Second']]);

        Livewire::test(ListAiContentDrafts::class)
            ->callAction('write', ['type' => AiContentDraft::TYPE_CAPTION, 'product_id' => $this->product->getKey(), 'with_price' => true, 'notes' => '', 'language' => 'mix', 'versions' => 2])
            ->assertHasNoActionErrors()
            ->assertNotified(__(':count drafts written', ['count' => 2]));

        $this->assertSame(['First', 'Second'], AiContentDraft::query()->orderBy('id')->pluck('content')->all());
        $this->assertSame(AiContentDraft::STATUS_DRAFT, AiContentDraft::query()->first()->status);
        $this->assertSame(1, AiUsageLog::query()->where('feature', AiUsage::CONTENT)->count());

        $body = Http::recorded()->first()[0]->body();
        $this->assertStringContainsString('Warm and light.', $body);
        $this->assertStringContainsString('BDT 1800', $body);
        // The person's choice for this request wins over the shop's language; the brand voice still applies.
        $this->assertStringContainsString('the way Bangladeshi shops post online', $body);
        $this->assertStringContainsString('Friendly and short.', $body);
    }

    public function test_nothing_is_sent_while_the_tool_is_switched_off(): void
    {
        Http::fake();

        Livewire::test(ListAiContentDrafts::class)
            ->callAction('write', ['type' => AiContentDraft::TYPE_SMS, 'notes' => 'Sale today', 'language' => 'en', 'versions' => 1])
            ->assertNotified(__('Nothing was written'));

        Http::assertNothingSent();
        $this->assertSame(0, AiContentDraft::query()->count());
    }

    public function test_a_changed_text_needs_approval_again(): void
    {
        $draft = $this->draft();

        Livewire::test(ListAiContentDrafts::class)->callTableAction('approve', $draft);
        $this->assertTrue($draft->fresh()->isApproved());
        $this->assertSame($this->admin->getKey(), $draft->fresh()->approved_by);

        Livewire::test(ListAiContentDrafts::class)->callTableAction('edit', $draft, data: ['content' => 'নতুন লেখা']);

        $this->assertSame('নতুন লেখা', $draft->fresh()->content);
        $this->assertFalse($draft->fresh()->isApproved());
    }

    public function test_an_approved_draft_makes_a_picture_from_the_product_photo_and_nothing_is_attached(): void
    {
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'OpenAI', 'api_format' => 'openai', 'model' => 'gpt-image-2.5-flare', 'api_key' => 'sk-live', 'is_default' => true],
        ]);
        $this->company->refresh();
        $draft = $this->draft();
        Queue::fake();

        Livewire::test(ListAiContentDrafts::class)->assertTableActionHidden('makePicture', $draft);
        $draft->approve($this->admin);
        Livewire::test(ListAiContentDrafts::class)->callTableAction('makePicture', $draft->fresh());

        $image = GeneratedImage::query()->sole();
        $this->assertSame(GeneratedImage::OPERATION_IMAGE_TO_IMAGE, $image->operation);
        $this->assertSame('products/jacket.jpg', $image->reference_image_path);
        $this->assertSame($this->product->getKey(), $image->for_product_id);
        $this->assertSame($image->getKey(), $draft->fresh()->generated_image_id);
        $this->assertSame('products/jacket.jpg', $this->product->fresh()->image);
        Queue::assertPushed(GenerateImageJob::class, 1);
    }

    public function test_the_ad_form_opens_filled_from_an_approved_draft(): void
    {
        MetaAdAccount::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Main', 'currency' => 'BDT', 'is_active' => true,
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'x', 'ad_account_id' => '1'],
        ]);
        $draft = $this->draft(['type' => AiContentDraft::TYPE_AD_COPY, 'headline' => 'Warm deal', 'content' => 'Stay warm.']);

        // Not approved yet: the form stays empty.
        Livewire::withQueryParams(['draftId' => $draft->getKey()])->test(CreateMetaAdCampaign::class)->assertSet('data.headline', null);

        $draft->approve($this->admin);
        Livewire::withQueryParams(['draftId' => $draft->getKey()])->test(CreateMetaAdCampaign::class)
            ->assertSet('data.headline', 'Warm deal')
            ->assertSet('data.primary_text', 'Stay warm.')
            ->assertSet('data.product_id', $this->product->getKey());

        // Looking at every company at once: the ad account is still the draft's own, not the first by name.
        $other = Company::query()->create([
            'name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        MetaAdAccount::query()->create([
            'company_id' => $other->getKey(), 'name' => 'Alpha', 'currency' => 'BDT', 'is_active' => true,
            'credentials' => ['app_id' => 'x', 'app_secret' => 'x', 'access_token' => 'x', 'ad_account_id' => '2'],
        ]);
        app(CompanyContext::class)->all();

        Livewire::withQueryParams(['draftId' => $draft->getKey()])->test(CreateMetaAdCampaign::class)
            ->assertSet('data.account_id', MetaAdAccount::query()->withoutGlobalScopes()->where('name', 'Main')->value('id'));
    }

    public function test_a_deleted_draft_goes_to_trash_and_others_cannot_open_the_tool(): void
    {
        $draft = $this->draft();

        Livewire::test(ListAiContentDrafts::class)->callTableAction('delete', $draft, data: ['confirmation' => __('Social media post').' #'.$draft->getKey()]);
        $this->assertSoftDeleted($draft);
        Livewire::test(TrashedAiContentDrafts::class)->assertCanSeeTableRecords([$draft]);

        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $manager->companies()->attach($this->company, ['role' => 'manager', 'is_default' => true]);
        $this->actingAs($manager)->withSession(['current_company_id' => $this->company->getKey()]);

        Livewire::test(ListAiContentDrafts::class)->assertForbidden();
        $this->assertFalse($manager->can('delete', $draft));
    }
}
