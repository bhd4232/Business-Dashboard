<?php

namespace Tests\Feature;

use App\Console\Commands\ProcessFormCaptures;
use App\Filament\Resources\WebsiteFormCaptures\Pages\ListWebsiteFormCaptures;
use App\Filament\Resources\WebsiteFormCaptures\Pages\ViewWebsiteFormCapture;
use App\Filament\Resources\WebsiteFormCaptures\WebsiteFormCaptureResource;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\WebsiteFormCapture;
use App\Services\CompanyContext;
use App\Services\Crm\FormCaptureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Unfinished website forms (Noor Solar move: the website staff app's "unsubmitted form capture"): what is kept, when it
 * becomes "needs follow-up", who is alerted, what becomes of it, and what staff can do with it.
 */
class FormCaptureTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $token;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy', 'slug' => 'noor-solar', 'domain' => 'noor.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'NSE', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'site_type' => StorefrontSetting::SITE_NEXTJS, 'is_published' => true, 'nextjs_site_enabled' => true]);
        [, $this->token] = CompanyApiKey::generate($this->company);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true, 'name' => 'Sales Sultana']);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    private function send(array $body): TestResponse
    {
        $response = $this->postJson('/api/v1/storefront/form-captures', $body, ['Authorization' => 'Bearer '.$this->token]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['capture_key' => 'tab-0001-aaaaaaaa', 'form_id' => 'quote', 'phone' => '+880 1712-345678', 'name' => 'Rahim', 'page_path' => '/en/product/jinko-620w'];
    }

    // ------------------------------------------------------------ what is kept

    public function test_what_a_visitor_typed_is_kept_and_answered_with_no_content(): void
    {
        Product::query()->create(['name' => 'Jinko 620W', 'slug' => 'jinko-620w', 'sku' => 'J620', 'price' => 1, 'sale_price' => 1, 'stock' => 5]);

        $this->send($this->payload(['product_slug' => 'jinko-620w', 'product_name' => 'Jinko 620W', 'utm_source' => 'facebook', 'locale' => 'bn', 'client_ip' => '203.0.113.7']))->assertNoContent();

        $capture = WebsiteFormCapture::query()->sole();
        $this->assertSame('01712345678', $capture->phone, 'written the way the ERP writes a phone number');
        $this->assertSame('captured', $capture->status);
        $this->assertSame('quote', $capture->form_id);
        $this->assertSame(Product::query()->value('id'), $capture->product_id);
        $this->assertSame('facebook', $capture->utm_source);
        $this->assertSame(32, strlen((string) $capture->ip_hash), 'only a hash of the address is kept');
        $this->assertStringNotContainsString('203.0.113.7', (string) $capture->ip_hash);
    }

    public function test_the_same_tab_and_form_update_one_row_and_keep_what_was_typed_before(): void
    {
        $this->send($this->payload(['email' => 'Rahim@Example.test']))->assertNoContent();
        $this->send($this->payload(['name' => 'Rahim Uddin', 'location' => 'Gazipur']))->assertNoContent();

        $capture = WebsiteFormCapture::query()->sole();
        $this->assertSame('Rahim Uddin', $capture->name);
        $this->assertSame('Gazipur', $capture->location);
        $this->assertSame('rahim@example.test', $capture->email, 'a field the later call leaves out is not wiped');
    }

    public function test_a_row_staff_handled_is_never_reopened(): void
    {
        $this->send($this->payload())->assertNoContent();
        WebsiteFormCapture::query()->sole()->forceFill(['status' => 'dismissed', 'name' => 'Rahim'])->save();

        $this->send($this->payload(['name' => 'Changed']))->assertNoContent();

        $this->assertSame(['dismissed', 'Rahim'], [WebsiteFormCapture::query()->sole()->status, WebsiteFormCapture::query()->sole()->name]);
    }

    public function test_nothing_is_kept_for_a_bot_a_strange_form_or_no_way_to_ring_back(): void
    {
        $this->send($this->payload(['website' => 'http://spam.example']))->assertNoContent();
        $this->send($this->payload(['form_id' => 'no-such-form']))->assertNoContent();
        $this->send($this->payload(['phone' => null]))->assertNoContent();
        $this->send($this->payload(['capture_key' => 'bad key!', 'phone' => '01712345678']))->assertNoContent();
        $this->send($this->payload(['email' => 'not-an-email', 'phone' => null]))->assertNoContent();

        $this->assertSame(0, WebsiteFormCapture::query()->count());
    }

    public function test_a_late_beacon_after_a_request_was_sent_is_not_an_unfinished_form(): void
    {
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);

        $this->send($this->payload())->assertNoContent();

        $capture = WebsiteFormCapture::query()->sole();
        $this->assertSame('converted', $capture->status);
        $this->assertSame($lead->getKey(), $capture->lead_id);
    }

    public function test_a_request_sent_through_the_quote_form_ends_the_rows_of_that_tab_and_of_that_phone(): void
    {
        $this->send($this->payload(['capture_key' => 'tab-0001-aaaaaaaa']))->assertNoContent();
        $this->send($this->payload(['capture_key' => 'tab-0002-bbbbbbbb', 'form_id' => 'contact']))->assertNoContent();
        $this->send(['capture_key' => 'tab-0003-cccccccc', 'form_id' => 'contact', 'phone' => '01999999999'])->assertNoContent();

        $this->postJson('/api/v1/storefront/quote-requests', [
            'capture_key' => 'tab-0001-aaaaaaaa', 'name' => 'Rahim', 'phone' => '01712345678', 'items' => [['name' => 'Panel']],
        ], ['Authorization' => 'Bearer '.$this->token])->assertCreated();
        app(CompanyContext::class)->set($this->company);

        $statuses = WebsiteFormCapture::query()->pluck('status', 'capture_key');
        $this->assertSame('converted', $statuses['tab-0001-aaaaaaaa']);
        $this->assertSame('converted', $statuses['tab-0002-bbbbbbbb'], 'the same phone within a week');
        $this->assertSame('captured', $statuses['tab-0003-cccccccc'], 'another person is still typing');
        $this->assertSame(Lead::query()->value('id'), WebsiteFormCapture::query()->where('capture_key', 'tab-0001-aaaaaaaa')->value('lead_id'));
    }

    public function test_the_api_needs_the_companys_key_and_rows_are_per_company(): void
    {
        $this->postJson('/api/v1/storefront/form-captures', $this->payload())->assertUnauthorized();

        $this->send($this->payload())->assertNoContent();
        $other = Company::query()->create(['name' => 'Retail Co', 'slug' => 'retail', 'domain' => 'retail.example.test', 'domain_verified' => true, 'invoice_prefix' => 'RET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);

        $this->assertSame(0, WebsiteFormCapture::query()->count());
    }

    // ------------------------------------------------------------ "needs follow-up", alerts, retention

    public function test_a_form_nobody_sent_becomes_needs_follow_up_and_staff_are_alerted(): void
    {
        $this->send($this->payload())->assertNoContent();
        $this->travel(FormCaptureService::ABANDON_AFTER_MINUTES - 1)->minutes();
        $this->artisan('crm:process-form-captures')->assertSuccessful();
        $this->assertSame('captured', WebsiteFormCapture::query()->sole()->status, 'still within the quarter of an hour');

        $this->travel(2)->minutes();
        $this->artisan('crm:process-form-captures')->assertSuccessful();
        app(CompanyContext::class)->set($this->company);

        $capture = WebsiteFormCapture::query()->sole();
        $this->assertSame('abandoned', $capture->status);
        $this->assertFalse($capture->known_customer);
        $this->assertNotNull($capture->notified_at);
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $this->admin->getKey())->count());

        // Running again alerts nobody twice.
        $this->artisan('crm:process-form-captures')->assertSuccessful();
        $this->assertSame(1, DatabaseNotification::query()->where('notifiable_id', $this->admin->getKey())->count());
    }

    public function test_someone_who_is_already_a_lead_or_a_customer_is_flagged_and_not_alerted(): void
    {
        Customer::query()->create(['name' => 'Known Customer', 'phone' => '01811111111', 'email' => 'known@example.test']);
        $this->send(['capture_key' => 'tab-known-0001', 'form_id' => 'contact', 'phone' => '01811111111'])->assertNoContent();
        Lead::query()->create(['name' => 'Old Lead', 'phone' => '01822222222', 'source' => 'phone_call', 'status' => 'new'])->forceFill(['created_at' => now()->subDay()])->save();
        $this->send(['capture_key' => 'tab-known-0002', 'form_id' => 'contact', 'phone' => '01822222222'])->assertNoContent();

        $this->travel(20)->minutes();
        $this->artisan('crm:process-form-captures')->assertSuccessful();
        app(CompanyContext::class)->set($this->company);

        $rows = WebsiteFormCapture::query()->get();
        $this->assertTrue($rows->every(fn (WebsiteFormCapture $row): bool => $row->status === 'abandoned' && $row->known_customer === true && $row->notified_at === null));
        $this->assertSame(0, DatabaseNotification::query()->count());
    }

    public function test_old_rows_that_are_not_leads_are_deleted_and_leads_are_kept(): void
    {
        $this->send(['capture_key' => 'tab-old-00001', 'form_id' => 'footer', 'email' => 'old@example.test'])->assertNoContent();
        $this->send(['capture_key' => 'tab-old-00002', 'form_id' => 'footer', 'email' => 'lead@example.test'])->assertNoContent();
        WebsiteFormCapture::query()->where('capture_key', 'tab-old-00002')->update(['status' => 'converted']);

        $this->travel(FormCaptureService::RETENTION_DAYS + 1)->days();
        $this->artisan('crm:process-form-captures')->assertSuccessful();
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(['tab-old-00002'], WebsiteFormCapture::query()->pluck('capture_key')->all());
    }

    // ------------------------------------------------------------ staff: lead, contacted, dismissed, spam

    public function test_staff_turn_a_form_into_a_lead_with_its_product_and_page(): void
    {
        Product::query()->create(['name' => 'Jinko 620W', 'slug' => 'jinko-620w', 'sku' => 'J620', 'price' => 1, 'sale_price' => 1, 'stock' => 5]);
        $this->send($this->payload(['product_slug' => 'jinko-620w', 'product_name' => 'Jinko 620W', 'utm_campaign' => 'winter']))->assertNoContent();
        $capture = WebsiteFormCapture::query()->sole();

        $lead = app(FormCaptureService::class)->convertToLead($capture, $this->admin);

        $this->assertSame('website', $lead->source);
        $this->assertSame('contacted', $lead->status);
        $this->assertSame('Rahim', $lead->name);
        $this->assertSame('01712345678', $lead->phone);
        $this->assertSame('/en/product/jinko-620w', $lead->source_page);
        $this->assertSame('winter', $lead->utm_campaign);
        $this->assertStringStartsWith('Q-'.now()->format('Y').'-', (string) $lead->reference);
        $this->assertSame('Jinko 620W', $lead->items()->sole()->name);
        $this->assertSame(1, $lead->activities()->count());
        $this->assertSame(['converted', $lead->getKey()], [$capture->fresh()->status, $capture->fresh()->lead_id]);

        // Doing it again returns the same lead.
        $this->assertTrue(app(FormCaptureService::class)->convertToLead($capture->fresh(), $this->admin)->is($lead));
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_the_screen_lists_the_forms_and_staff_use_its_actions(): void
    {
        $this->send($this->payload())->assertNoContent();
        $this->send($this->payload(['capture_key' => 'tab-0002-bbbbbbbb', 'form_id' => 'contact', 'name' => 'Karim', 'phone' => '01833333333']))->assertNoContent();
        $this->send($this->payload(['capture_key' => 'tab-0003-cccccccc', 'form_id' => 'footer', 'name' => 'Third', 'phone' => '01844444444']))->assertNoContent();
        WebsiteFormCapture::query()->update(['status' => 'abandoned']);
        $first = WebsiteFormCapture::query()->where('capture_key', 'tab-0001-aaaaaaaa')->sole();
        $second = WebsiteFormCapture::query()->where('capture_key', 'tab-0002-bbbbbbbb')->sole();
        $third = WebsiteFormCapture::query()->where('capture_key', 'tab-0003-cccccccc')->sole();

        Livewire::actingAs($this->admin)->test(ListWebsiteFormCaptures::class)
            ->assertSee('Rahim')
            ->assertSee('01712345678')
            ->assertSee(__('Needs follow-up'));

        Livewire::actingAs($this->admin)->test(ViewWebsiteFormCapture::class, ['record' => $first->getRouteKey()])
            ->callAction('createLead');
        $this->assertSame('converted', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->lead_id);

        Livewire::actingAs($this->admin)->test(ViewWebsiteFormCapture::class, ['record' => $second->getRouteKey()])
            ->callAction('markContacted', ['note' => 'Will call back'])
            ->assertNotified(__('Marked as contacted'));
        $this->assertSame(['contacted', 'Sales Sultana', 'Will call back'], [$second->fresh()->status, $second->fresh()->contacted_by, $second->fresh()->note]);

        Livewire::actingAs($this->admin)->test(ViewWebsiteFormCapture::class, ['record' => $third->getRouteKey()])
            ->callAction('markSpam');
        $this->assertSame('spam', $third->fresh()->status);

        // A handled form offers no more actions.
        Livewire::actingAs($this->admin)->test(ViewWebsiteFormCapture::class, ['record' => $third->getRouteKey()])
            ->assertActionHidden('createLead')
            ->assertActionHidden('markContacted');
    }

    public function test_only_staff_who_may_see_the_crm_may_open_the_screen_and_only_managers_act(): void
    {
        $capture = WebsiteFormCapture::query()->create(['capture_key' => 'tab-x-000001', 'form_id' => 'quote', 'phone' => '01712345678', 'status' => 'abandoned']);
        $outsider = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->actingAs($outsider);

        $this->assertFalse(WebsiteFormCaptureResource::canViewAny());

        Livewire::actingAs($outsider)->test(ViewWebsiteFormCapture::class, ['record' => $capture->getRouteKey()])->assertForbidden();
    }

    public function test_the_command_loops_over_every_company(): void
    {
        $this->send($this->payload())->assertNoContent();
        $other = Company::query()->create(['name' => 'Retail Co', 'slug' => 'retail', 'domain' => 'retail.example.test', 'domain_verified' => true, 'invoice_prefix' => 'RET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        WebsiteFormCapture::query()->create(['capture_key' => 'tab-retail-001', 'form_id' => 'quote', 'phone' => '01712345679', 'status' => 'captured']);
        app(CompanyContext::class)->clear();

        $this->travel(30)->minutes();
        $this->artisan(ProcessFormCaptures::class)->assertSuccessful();

        $this->assertSame(['abandoned', 'abandoned'], WebsiteFormCapture::query()->withoutGlobalScopes()->orderBy('id')->pluck('status')->all());
    }
}
