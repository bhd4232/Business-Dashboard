<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\ResellerProductPrices\Pages\ListResellerProductPrices;
use App\Filament\Resources\ResellerProductPrices\ResellerProductPriceResource;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerPricing;
use App\Support\ResellerBuyingRate;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request (2026-11-12): the admin fills in the suggested selling price of
 * many products without variations at once, like the variation list. A product
 * with no suggested price keeps suggesting its own sale price.
 */
class ResellerProductPriceToolTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Company $other;

    protected User $admin;

    protected Product $cap;

    protected Product $mug;

    protected Product $priced;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->makeCompany('Price Co', 'price-co');
        $this->other = $this->makeCompany('Elsewhere Co', 'elsewhere-co');
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->cap = $this->product($this->company, 'Cap', 'CAP-1', 300);
        $this->mug = $this->product($this->company, 'Mug', 'MUG-1', 200);
        $this->priced = $this->product($this->company, 'Bottle', 'BOT-1', 250, suggested: 400);
    }

    public function test_it_lists_the_active_products_without_variations_of_this_company_only(): void
    {
        $variable = $this->product($this->company, 'Shirt', 'SHIRT-1', 300, variants: true);
        $inactive = $this->product($this->company, 'Old cap', 'CAP-OLD', 300, active: false);
        $foreign = $this->product($this->other, 'Their cap', 'THEIR-1', 300);

        Livewire::test(ListResellerProductPrices::class)
            ->assertCanSeeTableRecords([$this->cap, $this->mug, $this->priced])
            ->assertCanNotSeeTableRecords([$variable, $inactive, $foreign]);
    }

    public function test_the_filter_shows_what_still_has_no_suggested_price(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->filterTable('no_suggested_price')
            ->assertCanSeeTableRecords([$this->cap, $this->mug])
            ->assertCanNotSeeTableRecords([$this->priced]);
    }

    public function test_the_filter_shows_what_still_has_no_reseller_wholesale_rate(): void
    {
        $this->cap->update(['reseller_wholesale_rate' => 275]);

        Livewire::test(ListResellerProductPrices::class)
            ->filterTable('no_reseller_wholesale_rate')
            ->assertCanSeeTableRecords([$this->mug, $this->priced])
            ->assertCanNotSeeTableRecords([$this->cap]);
    }

    public function test_a_reseller_wholesale_rate_typed_in_the_row_is_saved_and_a_blank_one_clears_it(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->call('updateTableColumnState', 'reseller_wholesale_rate', (string) $this->cap->getKey(), '275.5')
            ->call('updateTableColumnState', 'reseller_wholesale_rate', (string) $this->mug->getKey(), '');

        $this->assertSame(275.5, (float) $this->cap->fresh()->reseller_wholesale_rate);
        $this->assertNull($this->mug->fresh()->reseller_wholesale_rate);
        // The sale price is never touched.
        $this->assertSame(300.0, $this->cap->fresh()->baseSellingPrice());
    }

    public function test_a_price_typed_in_the_row_is_saved_and_a_blank_one_clears_it(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->call('updateTableColumnState', 'reseller_suggested_price', (string) $this->cap->getKey(), '599.5')
            ->call('updateTableColumnState', 'reseller_suggested_price', (string) $this->priced->getKey(), '');

        $this->assertSame(599.5, $this->cap->fresh()->resellerSuggestedPrice());
        $this->assertSame(250.0, $this->priced->fresh()->resellerSuggestedPrice()); // back to its sale price
        $this->assertNull($this->priced->fresh()->reseller_suggested_price);
        // The sale price is never touched.
        $this->assertSame(300.0, $this->cap->fresh()->baseSellingPrice());
    }

    public function test_a_negative_or_text_price_is_not_saved(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->call('updateTableColumnState', 'reseller_suggested_price', (string) $this->cap->getKey(), '-5')
            ->call('updateTableColumnState', 'reseller_suggested_price', (string) $this->mug->getKey(), 'abc');

        $this->assertNull($this->cap->fresh()->reseller_suggested_price);
        $this->assertNull($this->mug->fresh()->reseller_suggested_price);
    }

    public function test_the_same_price_can_be_set_on_several_products_and_cleared_again(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->callTableBulkAction('setSamePrice', [$this->cap, $this->mug], data: ['price' => 750])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(750.0, $this->cap->fresh()->resellerSuggestedPrice());
        $this->assertSame(750.0, $this->mug->fresh()->resellerSuggestedPrice());
        $this->assertSame(400.0, $this->priced->fresh()->resellerSuggestedPrice()); // not selected

        Livewire::test(ListResellerProductPrices::class)
            ->callTableBulkAction('setSamePrice', [$this->cap], data: ['price' => 0])
            ->assertHasTableBulkActionErrors(['price']);
        $this->assertSame(750.0, $this->cap->fresh()->resellerSuggestedPrice());

        Livewire::test(ListResellerProductPrices::class)
            ->callTableBulkAction('clearPrice', [$this->cap, $this->priced]);

        $this->assertNull($this->cap->fresh()->reseller_suggested_price);
        $this->assertNull($this->priced->fresh()->reseller_suggested_price);
        $this->assertSame(750.0, $this->mug->fresh()->resellerSuggestedPrice());
    }

    public function test_the_phone_card_uses_compact_markup_and_updates_prices(): void
    {
        Livewire::test(ListResellerProductPrices::class)
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-price-card')
            ->call('updatePhonePrice', $this->cap->getKey(), 'reseller_wholesale_rate', '275.5')
            ->call('updatePhonePrice', $this->cap->getKey(), 'reseller_suggested_price', '599.5');

        $this->assertSame(275.5, (float) $this->cap->fresh()->reseller_wholesale_rate);
        $this->assertSame(599.5, $this->cap->fresh()->resellerSuggestedPrice());
        $this->assertSame(300.0, $this->cap->fresh()->baseSellingPrice());
    }

    public function test_the_reseller_side_suggests_the_admins_price_and_falls_back_to_the_sale_price(): void
    {
        $service = app(ResellerOrderPlacementService::class);

        $this->assertSame(400.0, $service->suggestedPrice($this->priced));
        $this->assertSame(300.0, $service->suggestedPrice($this->cap));
    }

    public function test_staff_can_save_the_reseller_wholesale_rate_on_the_simple_product_form(): void
    {
        $page = Livewire::test(EditProduct::class, ['record' => $this->cap->getKey()])
            ->assertFormFieldExists('reseller_wholesale_rate');

        // Owner request: the reseller wholesale rate sits before the suggested selling price.
        $fields = array_keys($page->instance()->form->getFlatFields(withHidden: true));
        $wholesale = array_search('reseller_wholesale_rate', $fields, true);
        $suggested = array_search('reseller_suggested_price', $fields, true);
        $this->assertNotFalse($wholesale);
        $this->assertNotFalse($suggested);
        $this->assertLessThan($suggested, $wholesale);

        $page->set('data.reseller_wholesale_rate', 275)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(275.0, (float) $this->cap->fresh()->reseller_wholesale_rate);
        $this->assertSame(300.0, $this->cap->fresh()->baseSellingPrice());
    }

    public function test_an_explicit_reseller_wholesale_rate_wins_over_the_wholesale_tier(): void
    {
        $this->cap->update([
            'tier_prices' => [['min_qty' => 1, 'price' => 300]],
            'reseller_wholesale_rate' => 275,
        ]);

        $this->assertSame(285.0, ResellerPricing::basePrice($this->cap->fresh(), new ResellerBuyingRate(10)));
    }

    public function test_only_staff_who_may_view_products_and_only_with_the_reseller_module_on_get_the_page(): void
    {
        $this->assertTrue(ResellerProductPriceResource::canViewAny());

        UserRole::query()->create(['name' => 'Sales only', 'slug' => 'sales-only', 'permissions' => ['sales.view'], 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'sales-only', 'is_active' => true]));
        $this->assertFalse(ResellerProductPriceResource::canViewAny());

        $this->actingAs($this->admin);
        $this->company->forceFill(['reseller_module_enabled' => false])->save();
        app(CompanyContext::class)->set($this->company->fresh());
        $this->assertFalse(ResellerProductPriceResource::canViewAny());
    }

    protected function makeCompany(string $name, string $slug): Company
    {
        return Company::query()->create([
            'name' => $name, 'slug' => $slug, 'domain' => $slug.'.example.test', 'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function product(Company $company, string $name, string $sku, float $salePrice, ?float $suggested = null, bool $variants = false, bool $active = true): Product
    {
        $category = Category::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->getKey(), 'slug' => 'things'],
            ['name' => 'Things', 'is_active' => true],
        );

        return Product::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(), 'category_id' => $category->getKey(), 'name' => $name, 'sku' => $sku,
            'price' => $salePrice, 'sale_price' => $salePrice, 'reseller_suggested_price' => $suggested, 'cost_price' => 90,
            'stock' => 5, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'has_variants' => $variants,
            'is_active' => $active, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
    }
}
