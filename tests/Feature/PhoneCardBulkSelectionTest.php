<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Custom phone-card lists hide the table cells and show one card per row. The
 * selection checkbox lives in its own leading column and the bulk actions
 * trigger in the toolbar, so the phone cards must keep that column visible and
 * lay out the card beside it instead of hiding it with the desktop cells.
 */
class PhoneCardBulkSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Phone Bulk Co',
            'slug' => 'phone-bulk-co',
            'invoice_prefix' => 'PBC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_theme_keeps_selection_checkbox_visible_on_phone_card_rows(): void
    {
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $selector = '.zz-list-page .fi-ta-row:has(> .fi-ta-selection-cell):has(> .fi-ta-cell-phone-card, > [class*="-card-cell"])';
        $this->assertStringContainsString($selector.' {', $css);
        $this->assertStringContainsString('grid-template-columns: 1.75rem minmax(0, 1fr) !important;', $css);
        $this->assertStringContainsString('grid-template-areas: none !important;', $css);
        $this->assertStringContainsString($selector.' > .fi-ta-selection-cell {', $css);
        $this->assertStringContainsString($selector.' > .fi-ta-selection-cell input {', $css);
        $this->assertStringContainsString('width: 1.25rem;', $css);
        $this->assertStringContainsString('accent-color: var(--ol-accent);', $css);
        $this->assertStringContainsString($selector.' > td:has(> .fi-ta-actions) {', $css);
        $this->assertStringContainsString('grid-column: 1 / -1;', $css);
    }

    public function test_phone_card_lists_include_filament_bulk_selection_controls(): void
    {
        Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Phone Bulk Product',
            'sku' => 'PBC-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 3,
            'unit' => 'pcs',
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        Customer::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Phone Bulk Customer',
            'phone' => '01700000001',
            'opening_balance' => 0,
            'is_active' => true,
        ]);

        $products = $this->get('/admin/inventory/products')->assertOk()->getContent();
        $this->assertStringContainsString('zz-product-card', $products);
        $this->assertStringContainsString('fi-ta-record-checkbox', $products);
        $this->assertStringContainsString('fi-ta-selection-cell', $products);
        $this->assertStringContainsString('title="Bulk actions"', $products);

        $customers = $this->get('/admin/sales/customers')->assertOk()->getContent();
        $this->assertStringContainsString('zz-customer-card', $customers);
        $this->assertStringContainsString('fi-ta-record-checkbox', $customers);
        $this->assertStringContainsString('fi-ta-selection-cell', $customers);
        $this->assertStringContainsString('title="Bulk actions"', $customers);
    }
}
