<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WebsiteRequestCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Step 4d, staff side: the CSV of the website quotation requests, and the first-response time on the request's page.
 */
class LeadWebsiteRequestExportTest extends TestCase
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

    // ------------------------------------------------------------- the CSV

    public function test_the_file_has_the_headings_and_one_row_per_website_request_newest_first(): void
    {
        $first = $this->lead(['name' => 'First Buyer']);
        $second = $this->lead(['name' => 'Second Buyer']);
        $third = $this->lead(['name' => 'Third Buyer']);

        $response = $this->export();
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('website-quotation-requests.csv', (string) $response->headers->get('Content-Disposition'));

        $rows = $this->parse($response);

        $this->assertSame(WebsiteRequestCsvService::HEADINGS, $rows[0]);
        $this->assertCount(4, $rows);
        $this->assertSame([$third->reference, $second->reference, $first->reference], array_column(array_slice($rows, 1), 0), 'newest first');
    }

    public function test_only_website_requests_of_this_company_that_are_not_in_trash_are_exported(): void
    {
        $kept = $this->lead(['name' => 'Kept']);
        $this->lead(['name' => 'Facebook lead', 'source' => 'facebook', 'reference' => null]);
        $this->lead(['name' => 'Trashed'])->delete();

        $other = Company::query()->create(['name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH', 'is_active' => true]);
        Lead::query()->withoutGlobalScopes()->create([
            'company_id' => $other->getKey(), 'name' => 'Other company buyer', 'phone' => '01799999999', 'source' => 'website', 'status' => 'new',
        ]);

        $rows = $this->parse($this->export());

        $this->assertSame(['Kept'], array_column(array_slice($rows, 1), 2));
        $this->assertSame($kept->reference, $rows[1][0]);
    }

    public function test_a_row_carries_what_staff_and_the_buyer_filled_in(): void
    {
        $staff = User::factory()->create(['name' => 'Sales Sumon', 'role' => 'manager', 'is_active' => true]);
        $lead = $this->lead([
            'name' => 'Rahim Uddin', 'phone' => '01712345678', 'email' => 'rahim@example.test', 'company_name' => 'Rahim Textile Ltd',
            'location' => 'Gazipur', 'quantity_note' => '2 containers', 'status' => 'quoted', 'assigned_to' => $staff->getKey(),
            'source_page' => '/en/products/jinko-620w', 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'winter-sale',
            'note' => "Need it by March.\nPlease call.",
        ]);
        $lead->items()->create(['name' => 'Jinko 620W Panel', 'model' => 'JKM620N', 'quantity' => '500 pcs', 'sort_order' => 0]);
        $lead->items()->create(['name' => 'Hybrid Inverter 10kW', 'quantity' => '4', 'unit_note' => 'pcs', 'sort_order' => 1]);
        AttentionItem::query()->create([
            'company_id' => $this->company->getKey(), 'kind' => 'website_lead', 'lead_id' => $lead->getKey(),
            'opened_at' => now()->subHours(3), 'first_response_at' => now()->subHours(2)->subMinutes(30),
        ]);
        $this->quotation($lead, 'sent', 9950);

        $row = array_combine(WebsiteRequestCsvService::HEADINGS, $this->parse($this->export())[1]);

        $this->assertSame($lead->reference, $row['Reference']);
        $this->assertSame('Rahim Uddin', $row['Name']);
        $this->assertSame('01712345678', $row['Phone']);
        $this->assertSame('rahim@example.test', $row['Email']);
        $this->assertSame('Rahim Textile Ltd', $row['Company']);
        $this->assertSame('Jinko 620W Panel [JKM620N] x 500 pcs | Hybrid Inverter 10kW x 4 (pcs)', $row['Items']);
        $this->assertSame('2 containers', $row['Quantity']);
        $this->assertSame('Gazipur', $row['Location']);
        $this->assertSame('Quoted', $row['Status']);
        $this->assertSame('Sales Sumon', $row['Assigned to']);
        $this->assertSame('30', $row['Minutes to first response']);
        $this->assertNotSame('', $row['First response']);
        $this->assertSame('/en/products/jinko-620w', $row['Page it was sent from']);
        $this->assertSame('facebook', $row['Campaign source']);
        $this->assertSame('cpc', $row['Campaign medium']);
        $this->assertSame('winter-sale', $row['Campaign name']);
        $this->assertStringStartsWith('QT-', $row['Quotation']);
        $this->assertSame('Sent', $row['Quotation status']);
        $this->assertSame('9950.00', $row['Quotation total']);
        $this->assertSame("Need it by March.\nPlease call.", $row['Message']);
        $this->assertSame(Lead::query()->count(), 1);
        $this->assertNotSame('', $row['Date']);
    }

    public function test_a_request_nobody_has_answered_or_priced_has_empty_cells_for_those(): void
    {
        $this->lead(['name' => 'Waiting Buyer']);

        $row = array_combine(WebsiteRequestCsvService::HEADINGS, $this->parse($this->export())[1]);

        foreach (['Assigned to', 'First response', 'Minutes to first response', 'Quotation', 'Quotation status', 'Quotation total', 'Items'] as $empty) {
            $this->assertSame('', $row[$empty], $empty);
        }
    }

    public function test_a_draft_quotation_is_not_in_the_file_and_the_newest_shared_one_is(): void
    {
        $lead = $this->lead();
        $this->quotation($lead, 'rejected', 100);
        $newest = $this->quotation($lead, 'accepted', 200);
        $this->quotation($lead, 'draft', 300);

        $row = array_combine(WebsiteRequestCsvService::HEADINGS, $this->parse($this->export())[1]);

        $this->assertSame($newest->quotation_number, $row['Quotation']);
        $this->assertSame('Accepted', $row['Quotation status']);
        $this->assertSame('200.00', $row['Quotation total']);
    }

    public function test_a_cell_that_would_run_as_a_formula_in_excel_is_made_text(): void
    {
        $this->lead(['name' => '=HYPERLINK("http://evil.test","click")', 'company_name' => '+cmd|calc', 'note' => '@SUM(A1)']);

        $row = array_combine(WebsiteRequestCsvService::HEADINGS, $this->parse($this->export())[1]);

        $this->assertStringStartsWith("'=", $row['Name']);
        $this->assertStringStartsWith("'+", $row['Company']);
        $this->assertStringStartsWith("'@", $row['Message']);
    }

    public function test_more_requests_than_one_chunk_are_all_exported_once(): void
    {
        foreach (range(1, 205) as $number) {
            $this->lead(['name' => 'Buyer '.$number]);
        }

        $rows = array_slice($this->parse($this->export()), 1);

        $this->assertCount(205, $rows);
        $this->assertCount(205, array_unique(array_column($rows, 0)));
        $this->assertSame('Buyer 205', $rows[0][2]);
        $this->assertSame('Buyer 1', $rows[204][2]);
    }

    public function test_staff_without_crm_rights_and_visitors_cannot_download_it(): void
    {
        $this->lead();
        $storekeeper = User::factory()->create(['role' => 'inventory_staff', 'is_active' => true]);

        $this->actingAs($storekeeper)->get(route('leads.export.website-requests'))->assertForbidden();

        auth()->logout();
        $this->get(route('leads.export.website-requests'))->assertRedirect();
    }

    public function test_the_lead_list_offers_the_export(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ListLeads::class)
            ->assertSee(__('Export website requests (CSV)'))
            ->assertSee(route('leads.export.website-requests'));
    }

    // ------------------------------------------------ first response on the page

    public function test_the_page_shows_when_staff_first_answered_and_the_answer_time_that_was_asked(): void
    {
        $lead = $this->lead();
        AttentionItem::query()->create([
            'company_id' => $this->company->getKey(), 'kind' => 'website_lead', 'lead_id' => $lead->getKey(),
            'opened_at' => now()->subHour(), 'due_at' => now()->addHour(), 'first_response_at' => now()->subMinutes(10),
        ]);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee(__('First response'))
            ->assertSee(__('Answer due by'))
            ->assertDontSee(__('Waiting for the first answer'))
            ->assertDontSee(__('Waiting: overdue'));
    }

    public function test_the_page_says_waiting_while_no_one_has_answered_and_overdue_after_the_due_time(): void
    {
        $waiting = $this->lead();
        AttentionItem::query()->create([
            'company_id' => $this->company->getKey(), 'kind' => 'website_lead', 'lead_id' => $waiting->getKey(),
            'opened_at' => now()->subMinutes(5), 'due_at' => now()->addHour(),
        ]);
        $late = $this->lead();
        AttentionItem::query()->create([
            'company_id' => $this->company->getKey(), 'kind' => 'website_lead', 'lead_id' => $late->getKey(),
            'opened_at' => now()->subHours(5), 'due_at' => now()->subHours(2),
        ]);

        Livewire::actingAs($this->admin)->test(ViewLead::class, ['record' => $waiting->getRouteKey()])
            ->assertSee(__('Waiting for the first answer'))
            ->assertDontSee(__('Waiting: overdue'))
            ->assertDontSeeHtml('fi-color-danger');

        // Red only while it is overdue and still unanswered (a new request's own status badge is grey).
        Livewire::actingAs($this->admin)->test(ViewLead::class, ['record' => $late->getRouteKey()])
            ->assertSee(__('Waiting: overdue'))
            ->assertSeeHtml('fi-color-danger');
    }

    public function test_a_request_with_no_attention_item_shows_no_first_response_line(): void
    {
        $lead = $this->lead();

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertDontSee(__('First response'))
            ->assertDontSee(__('Answer due by'));
    }

    // ---------------------------------------------------------------- helpers

    protected function lead(array $attributes = []): Lead
    {
        return Lead::query()->create($attributes + ['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
    }

    protected function quotation(Lead $lead, string $status, float $total): Quotation
    {
        $quotation = Quotation::query()->create(['lead_id' => $lead->getKey(), 'status' => $status]);
        $product = Product::query()->first() ?? Product::query()->create([
            'name' => 'Export Panel', 'sku' => 'EXP-1', 'price' => 1, 'sale_price' => 1, 'cost_price' => 1, 'stock' => 0, 'unit' => 'pcs',
            'weight_kg' => 1, 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
        QuotationItem::query()->create(['quotation_id' => $quotation->getKey(), 'product_id' => $product->getKey(), 'quantity' => 1, 'unit_price' => $total]);

        return $quotation->fresh();
    }

    protected function export(): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('leads.export.website-requests'));
    }

    /** @return list<list<string|null>> */
    protected function parse(TestResponse $response): array
    {
        $handle = fopen('php://memory', 'w+');
        fwrite($handle, $response->streamedContent());
        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }
}
