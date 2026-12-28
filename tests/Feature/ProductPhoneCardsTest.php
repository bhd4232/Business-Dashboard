<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportFormatter;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The product list, its Trash and the bulk stock page on a phone, and dates in report tables. */
class ProductPhoneCardsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Card Co', 'slug' => 'card-co', 'invoice_prefix' => 'CC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Desk Lamp', 'sku' => 'LAMP-1',
            'sale_price' => 500, 'price' => 500, 'stock' => 3, 'reorder_level' => 5, 'is_active' => true,
            ...$attributes,
        ]);
    }

    public function test_the_list_card_speaks_the_screen_language_and_keeps_quiet_about_the_normal_status(): void
    {
        $this->product();

        $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])
            ->get('/admin/inventory/products')
            ->assertOk()
            ->assertSee('স্টক: ৩')
            ->assertSee('রিঅর্ডার লেভেল: ৫')
            ->assertDontSee('zz-product-card-chip">পাওয়া যাচ্ছে', false)
            ->assertSee('zz-card-list-page', false);
    }

    public function test_a_product_in_the_trash_has_a_card_that_opens_nothing(): void
    {
        $product = $this->product(['status' => Product::STATUS_COMING_SOON]);
        $product->delete();

        $this->get('/admin/inventory/products/trash')
            ->assertOk()
            ->assertSee('Desk Lamp')
            ->assertSee('zz-card-list-page', false)
            ->assertSee('<div  class="zz-product-card-link">', false);
    }

    public function test_bulk_stock_shows_a_card_with_its_own_stock_box(): void
    {
        $this->product();

        $this->get('/admin/inventory/products/bulk-stock')
            ->assertOk()
            ->assertSee('zz-bulk-stock-page', false)
            ->assertSee('In Stock: 3')
            ->assertSee('Short By: 2')
            ->assertSee('placeholder="New Stock"', false)
            ->assertSee('Nothing is saved until you press Save changes.');
    }

    public function test_report_tables_write_the_date_in_the_screen_language(): void
    {
        $column = ReportColumn::date('date', 'Date');
        app()->setLocale('bn');

        $this->assertSame('২৭ ডিসেম্বর ২০২৬', ReportFormatter::screen($column, '2026-12-27', true));
        $this->assertSame('27 Dec 2026', ReportFormatter::screen($column, '2026-12-27'));
    }
}
