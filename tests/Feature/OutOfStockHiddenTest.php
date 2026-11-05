<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Products;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerOrderPlacementService;
use App\Services\StorefrontCatalogService;
use App\Support\StorefrontListingCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: a product that is out of stock is hidden from the storefront and the reseller views (store,
 * portal product list, reseller order catalog, Next.js API) and comes back by itself once stock is added. A pre-order
 * product stays visible at zero stock, as the "In stock" filter already treats it.
 */
class OutOfStockHiddenTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Stock Test',
            'slug' => 'stock-test',
            'domain' => 'stock.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'STK',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();

        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'theme_color' => '#0F766E',
            'is_published' => true,
            'new_customer_delivery_advance_enabled' => false,
        ]);

        app(CompanyContext::class)->set($this->company);

        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Test Reseller',
            'phone' => '01900000123',
            'reseller_status' => 'approved',
            'reseller_slug' => 'stock-shop',
            'business_name' => 'Stock Shop',
            'password' => Hash::make('secret-password'),
            'is_active' => true,
        ]);
    }

    public function test_the_shop_page_lists_only_products_in_stock(): void
    {
        $this->product('Sold Out Item', 0);
        $this->product('Ready Item', 5);

        $this->get('http://stock.example.test/products')
            ->assertOk()
            ->assertSee('Ready Item')
            ->assertDontSee('Sold Out Item');
    }

    public function test_the_home_page_hides_a_sold_out_product(): void
    {
        $this->product('Sold Out Item', 0);
        $this->product('Ready Item', 5);

        $this->get('http://stock.example.test/')
            ->assertOk()
            ->assertSee('Ready Item')
            ->assertDontSee('Sold Out Item');
    }

    public function test_a_sold_out_product_page_is_not_found_and_does_not_show_as_a_related_product(): void
    {
        $soldOut = $this->product('Sold Out Item', 0);
        $ready = $this->product('Ready Item', 5);

        $this->get("http://stock.example.test/product/{$soldOut->slug}")->assertNotFound();
        $this->get("http://stock.example.test/product/{$ready->slug}")
            ->assertOk()
            ->assertDontSee('Sold Out Item');
    }

    public function test_a_pre_order_product_stays_visible_at_zero_stock(): void
    {
        $this->product('Pre Order Item', 0, preorder: true);

        $this->get('http://stock.example.test/products')
            ->assertOk()
            ->assertSee('Pre Order Item');
    }

    public function test_the_product_comes_back_when_stock_is_added(): void
    {
        $product = $this->product('Back Soon Item', 0);

        $this->get('http://stock.example.test/products')->assertDontSee('Back Soon Item');

        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 4]);

        $this->get('http://stock.example.test/products')->assertSee('Back Soon Item');
    }

    public function test_a_listing_cached_before_the_last_piece_sold_is_refreshed(): void
    {
        $product = $this->product('Last Piece Item', 1);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 1]);

        // The first visit fills the 10-minute listing cache.
        $this->get('http://stock.example.test/products')->assertSee('Last Piece Item');

        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'sale', 'quantity' => 1]);

        $this->get('http://stock.example.test/products')->assertDontSee('Last Piece Item');
    }

    public function test_selling_down_but_not_to_zero_leaves_the_listing_cache_alone(): void
    {
        StorefrontListingCache::forgetCompany($this->company->getKey());
        $generationBefore = $this->generation();

        StorefrontListingCache::forgetCompanyIfAvailabilityChanged($this->company->getKey(), 5, 3);
        StorefrontListingCache::forgetCompanyIfAvailabilityChanged($this->company->getKey(), 0, 0);

        $this->assertSame($generationBefore, $this->generation());

        StorefrontListingCache::forgetCompanyIfAvailabilityChanged($this->company->getKey(), 1, 0);

        $this->assertSame($generationBefore + 1, $this->generation());
    }

    public function test_a_variable_product_with_no_variant_stock_is_hidden(): void
    {
        $product = $this->product('Shirt', 0);
        $product->forceFill(['has_variants' => true])->save();
        ProductVariant::query()->create([
            'product_id' => $product->getKey(),
            'options' => ['Size' => 'Large'],
            'sku' => 'SHIRT-L',
            'stock' => 0,
            'is_active' => true,
        ]);

        $this->get('http://stock.example.test/products')->assertDontSee('Shirt');

        ProductVariant::query()->where('product_id', $product->getKey())->first()->update(['stock' => 3]);

        $this->get('http://stock.example.test/products')->assertSee('Shirt');
    }

    public function test_the_resellers_store_hides_a_sold_out_pick(): void
    {
        $soldOut = $this->product('Sold Out Item', 0);
        $ready = $this->product('Ready Item', 5);

        foreach ([$soldOut, $ready] as $product) {
            ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
        }

        $this->get('http://stock.example.test/store/stock-shop/products')
            ->assertOk()
            ->assertSee('Ready Item')
            ->assertDontSee('Sold Out Item');
    }

    public function test_the_reseller_portal_product_list_and_order_catalog_skip_sold_out_products(): void
    {
        $soldOut = $this->product('Sold Out Item', 0);
        $ready = $this->product('Ready Item', 5);

        foreach ([$soldOut, $ready] as $product) {
            ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
        }

        $this->assertSame(['Ready Item'], app(ResellerOrderPlacementService::class)->catalog($this->reseller)->pluck('name')->all());

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');

        Livewire::test(Products::class)
            ->assertCanSeeTableRecords([$ready])
            ->assertCanNotSeeTableRecords([$soldOut]);
    }

    public function test_the_next_js_catalog_hides_a_sold_out_product(): void
    {
        $this->product('Sold Out Item', 0);
        $this->product('Ready Item', 5);
        $this->product('Pre Order Item', 0, preorder: true);

        $names = (new StorefrontCatalogService($this->company))->visibleProducts()->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['Ready Item', 'Pre Order Item'], $names);
    }

    protected function generation(): int
    {
        return (int) Cache::get('storefront-products-generation:'.$this->company->getKey(), 0);
    }

    protected function product(string $name, int $stock, bool $preorder = false): Product
    {
        return Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => Str::upper(Str::random(8)),
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => $stock,
            'is_preorder' => $preorder,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }
}
