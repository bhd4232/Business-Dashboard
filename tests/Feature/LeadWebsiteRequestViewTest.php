<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadAttachment;
use App\Models\LeadItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The lead screen shows what a buyer sent through a website's quote form (company, place,
 * quantity, page, campaign and the products they listed), and only for leads that carry it.
 */
class LeadWebsiteRequestViewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company->fresh());
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    public function test_a_website_request_shows_its_details_and_items(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Rahim Uddin', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new',
            'company_name' => 'Rahim Textile Ltd', 'location' => 'Gazipur', 'quantity_note' => '2 containers',
            'source_page' => '/en/products/jinko-620w', 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'winter-sale',
        ]);
        $lead->items()->create(['name' => 'Jinko 620W Panel', 'model' => 'JKM620N', 'quantity' => '500 pcs', 'sort_order' => 0]);
        $lead->items()->create(['name' => 'Hybrid Inverter 10kW', 'quantity' => '4', 'unit_note' => 'pcs', 'sort_order' => 1]);

        $this->assertStringStartsWith('Q-'.now()->format('Y').'-', (string) $lead->reference);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee(__('Website request'))
            ->assertSee($lead->reference)
            ->assertSee('Rahim Textile Ltd')
            ->assertSee('Gazipur')
            ->assertSee('2 containers')
            ->assertSee('/en/products/jinko-620w')
            ->assertSee('winter-sale')
            ->assertSee(__('Requested items'))
            ->assertSee('Jinko 620W Panel')
            ->assertSee('JKM620N')
            ->assertSee('500 pcs')
            ->assertSee('Hybrid Inverter 10kW');
    }

    public function test_a_lead_from_anywhere_else_has_no_website_request_section(): void
    {
        $lead = Lead::query()->create(['name' => 'Walk-in Buyer', 'phone' => '01812345678', 'source' => 'walk_in', 'status' => 'new']);

        $this->assertNull($lead->reference);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('Walk-in Buyer')
            ->assertDontSee(__('Website request'));
    }

    public function test_the_section_reads_in_bangla_with_the_panel_language(): void
    {
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        LeadItem::query()->create(['lead_id' => $lead->getKey(), 'name' => 'Panel', 'sort_order' => 0]);

        app()->setLocale('bn');

        $this->assertSame('ওয়েবসাইট থেকে অনুরোধ', __('Website request'));

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('ওয়েবসাইট থেকে অনুরোধ')
            ->assertSee('চাওয়া পণ্য');
    }

    // ------------------------------------------------------------ the buyer's file

    public function test_the_lead_page_lists_the_files_with_a_staff_only_download_link(): void
    {
        Storage::fake('local');
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        $file = $this->attach($lead, 'My BOQ.pdf', '%PDF-1.4');

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee(__('Website request'))
            ->assertSee(__('Attached files'))
            ->assertSee('My BOQ.pdf')
            ->assertSee(route('lead-attachments.download', $file));
    }

    public function test_a_file_downloads_as_an_attachment_for_crm_staff_of_the_same_company_only(): void
    {
        Storage::fake('local');
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        $file = $this->attach($lead, 'offer.html', '<script>alert(1)</script>');
        $session = ['current_company_id' => $this->company->getKey(), 'current_company_selection_explicit' => true];

        $response = $this->actingAs($this->admin)->withSession($session)->get(route('lead-attachments.download', $file));
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('offer.html', (string) $response->headers->get('content-disposition'));
        $this->assertSame('nosniff', $response->headers->get('x-content-type-options'));
        $this->assertStringNotContainsString('text/html', (string) $response->headers->get('content-type'), 'A file from a stranger is never served as a web page.');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));

        // Staff without CRM access do not get it.
        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $accountant->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'accountant', 'is_default' => true]]);
        $this->actingAs($accountant)->withSession($session)->get(route('lead-attachments.download', $file))->assertNotFound();

        // Another company's staff do not get it, even with CRM access.
        $foreign = Company::query()->create(['name' => 'Foreign Co', 'slug' => 'foreign-co', 'domain' => 'foreign.example.test', 'invoice_prefix' => 'FOR', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        $foreignUser = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $foreignUser->companies()->syncWithoutDetaching([$foreign->getKey() => ['role' => 'sales_staff', 'is_default' => true]]);
        $this->actingAs($foreignUser)->withSession(['current_company_id' => $foreign->getKey(), 'current_company_selection_explicit' => true])
            ->get(route('lead-attachments.download', $file))->assertNotFound();

        // And a visitor who is not signed in is sent to the login, never given the file.
        Auth::logout();
        $this->flushSession();
        $this->get(route('lead-attachments.download', $file))->assertRedirect();
    }

    protected function attach(Lead $lead, string $filename, string $content): LeadAttachment
    {
        $path = app(CompanyStorageService::class)->putPrivate($this->company, 'lead-attachments', Str::uuid()->toString().'.bin', $content);

        return $lead->attachments()->create(['filename' => $filename, 'mime' => 'application/octet-stream', 'size' => strlen($content), 'path' => $path]);
    }
}
