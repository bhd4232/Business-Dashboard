<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ResellerProduct;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Market Hub catalog, reseller store front page and product page (docs/storefront-redesign PLAN.md P2). */
class MarketHubCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        StorefrontThemeRegistry::flushViewCache();
    }

    public function test_the_company_catalog_uses_the_market_hub_listing_with_translated_sort_labels(): void
    {
        [$company] = $this->store('hub-catalog.example.test');
        $category = Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Hub Audio', 'slug' => 'hub-audio', 'is_active' => true]);
        $speaker = $this->product($company, 'Catalog Speaker', ['category_id' => $category->getKey(), 'price' => 1000, 'sale_price' => 800]);
        $this->product($company, 'Catalog Lamp');
        ProductReview::query()->create(['company_id' => $company->getKey(), 'product_id' => $speaker->getKey(), 'customer_name' => 'Rafi', 'rating' => 4, 'status' => ProductReview::STATUS_APPROVED]);
        ProductReview::query()->create(['company_id' => $company->getKey(), 'product_id' => $speaker->getKey(), 'customer_name' => 'Mina', 'rating' => 1, 'status' => ProductReview::STATUS_PENDING]);

        $this->get('http://hub-catalog.example.test/products')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.products.index')
            ->assertSee('data-mh-catalog', false)
            ->assertDontSee('data-mh-store-home', false)
            ->assertSee('id="mh-catalog-title"', false)
            ->assertSee('All products')
            ->assertSee('2 products')
            ->assertSee('data-mh-category-chips', false)
            ->assertSee('Hub Audio')
            ->assertSee('<select id="sort" name="sort"', false)
            ->assertSee('<option value="price_asc"', false)
            ->assertSee('data-mh-product-grid', false)
            ->assertSee('Catalog Speaker')
            ->assertSee('Catalog Lamp')
            ->assertSee('20% off')
            // Only the approved review counts.
            ->assertSee('Rated 4.0 out of 5')
            ->assertSee('(1)', false)
            ->assertSee('data-quick-add-form', false);

        // The sort labels go through __(): the Bangla catalog shows them translated.
        app()->setLocale('bn');
        $this->assertNotSame('Price: Low to high', __('Price: Low to high'));
        $this->get('http://hub-catalog.example.test/products')
            ->assertOk()
            ->assertSee(__('Price: Low to high'))
            ->assertSee(__('Newest'));
        app()->setLocale('en');

        // A category page and a search use the same catalog layout.
        $this->get('http://hub-catalog.example.test/category/hub-audio')
            ->assertOk()
            ->assertSee('data-mh-catalog', false)
            ->assertSee('data-mh-category-chips', false)
            ->assertSee('Catalog Speaker')
            ->assertDontSee('Catalog Lamp');

        $this->get('http://hub-catalog.example.test/products?q=Nothing+here')
            ->assertOk()
            ->assertSee('data-mh-empty', false)
            ->assertSee('name="q" value="Nothing here"', false);
    }

    public function test_the_reseller_store_root_is_a_home_page_and_its_other_pages_are_the_catalog(): void
    {
        [$company] = $this->store('hub-store.example.test');
        $category = Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Store Kitchen', 'slug' => 'store-kitchen', 'is_active' => true]);
        Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Company Only Category', 'slug' => 'company-only', 'is_active' => true]);
        $reseller = $this->reseller($company, 'hub-store', 'Nila Home Store');
        $reseller->forceFill(['reseller_welcome_text' => 'Welcome to our little shop'])->save();

        $kettle = $this->product($company, 'Store Kettle', ['category_id' => $category->getKey()]);
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $kettle->getKey(), 'is_active' => true]);

        // No discounted product yet: the home page has no deals panel. The store's front page is the same home
        // layout as the company's (owner decision 2026-12-20), filled with the store's own products.
        $this->get('http://hub-store.example.test/store/hub-store')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.products.index')
            ->assertSee('data-mh-store-home', false)
            ->assertSee('data-mh-home', false)
            ->assertDontSee('data-mh-catalog', false)
            ->assertSee('<h1 class="sr-only">Nila Home Store</h1>', false)
            // The older welcome line shows under the store's name in the large hero card.
            ->assertSee('data-mh-hero', false)
            ->assertSeeInOrder(['data-mh-hero', 'Nila Home Store', 'Welcome to our little shop'], false)
            ->assertSee('data-mh-categories', false)
            ->assertSee('Store Kitchen')
            // Only the categories the store carries.
            ->assertDontSee('Company Only Category')
            ->assertDontSee('data-mh-deals', false)
            ->assertSee('data-mh-rail="new-arrivals"', false)
            ->assertSee('Store Kettle')
            ->assertSee('/store/hub-store/product/'.$kettle->slug, false)
            // No company blog or customer stories inside a reseller store.
            ->assertDontSee('data-mh-blog', false)
            ->assertDontSee('data-mh-testimonials', false);

        // A product sold below its regular price shows the deals panel.
        $blender = $this->product($company, 'Store Blender', ['category_id' => $category->getKey(), 'price' => 2000, 'sale_price' => 1500]);
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $blender->getKey(), 'is_active' => true]);

        $home = $this->get('http://hub-store.example.test/store/hub-store')
            ->assertOk()
            ->assertSee('data-mh-deals', false)
            ->assertSee('Store Blender');
        $this->assertStringContainsString('/store/hub-store/cart/items/'.$blender->slug, $home->getContent());

        // A category or a search inside the store is the catalog, with store-scoped links.
        $this->get('http://hub-store.example.test/store/hub-store/category/store-kitchen')
            ->assertOk()
            ->assertSee('data-mh-catalog', false)
            ->assertDontSee('data-mh-store-home', false)
            ->assertSee('/store/hub-store/products', false)
            ->assertSee('Store Kettle');

        $this->get('http://hub-store.example.test/store/hub-store/products?q=Kettle')
            ->assertOk()
            ->assertSee('data-mh-catalog', false)
            ->assertDontSee('data-mh-store-home', false)
            ->assertSee('Store Kettle')
            ->assertDontSee('Store Blender');
    }

    public function test_the_product_page_keeps_the_purchase_form_price_and_related_rail(): void
    {
        [$company, $setting] = $this->store('hub-product.example.test');
        $setting->forceFill(['whatsapp_number' => '01700000009'])->save();
        $category = Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Hub Phones', 'slug' => 'hub-phones', 'is_active' => true]);
        $phone = $this->product($company, 'Hub Phone X', ['category_id' => $category->getKey(), 'price' => 1000, 'sale_price' => 900, 'description' => 'A phone for every day.']);
        $this->product($company, 'Hub Phone Mini', ['category_id' => $category->getKey()]);
        ProductReview::query()->create(['company_id' => $company->getKey(), 'product_id' => $phone->getKey(), 'customer_name' => 'Rafi', 'rating' => 5, 'status' => ProductReview::STATUS_APPROVED]);

        $page = $this->get('http://hub-product.example.test/product/'.$phone->slug)
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.products.show')
            ->assertSee('data-product-page', false)
            ->assertSee('<h1 class="mh-pdp-title">Hub Phone X</h1>', false)
            ->assertSee('data-price', false)
            ->assertSee('mh-pdp-price is-sale', false)
            ->assertSee('Save ')
            ->assertSee('id="product-purchase-form"', false)
            ->assertSee('action="http://hub-product.example.test/cart/items/'.$phone->slug.'"', false)
            ->assertSee('name="quantity"', false)
            ->assertSee('name="buy_now"', false)
            ->assertSee('data-add-to-cart', false)
            ->assertSee('data-mobile-purchase-bar', false)
            ->assertSee('https://wa.me/01700000009', false)
            ->assertSee('Rated 5.0 out of 5')
            ->assertSee('A phone for every day.')
            ->assertSee('id="product-tab-shipping"', false)
            ->assertSee('data-mh-rail="related"', false)
            ->assertSee('Hub Phone Mini');

        // The gallery has no hover zoom (no element carries data-zoom-frame).
        $this->assertDoesNotMatchRegularExpression('/<[a-z]+\s[^>]*data-zoom-frame/', $page->getContent());
    }

    public function test_the_reseller_product_page_stays_in_the_store_with_moq_one(): void
    {
        [$company] = $this->store('hub-store-product.example.test');
        $category = Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Store Tools', 'slug' => 'store-tools', 'is_active' => true]);
        $reseller = $this->reseller($company, 'tool-shop', 'Tool Shop BD');
        $drill = $this->product($company, 'Store Drill', ['category_id' => $category->getKey(), 'moq' => 10]);
        $saw = $this->product($company, 'Store Saw', ['category_id' => $category->getKey()]);
        $this->product($company, 'Not In Store Hammer', ['category_id' => $category->getKey()]);
        foreach ([$drill, $saw] as $item) {
            ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $item->getKey(), 'is_active' => true]);
        }

        $this->get('http://hub-store-product.example.test/store/tool-shop/product/'.$drill->slug)
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.products.show')
            ->assertSee('Store Drill')
            ->assertSee('action="http://hub-store-product.example.test/store/tool-shop/cart/items/'.$drill->slug.'"', false)
            // A reseller store sells from one piece (owner decision 2026-11-07).
            ->assertSee('name="quantity" value="1" min="1"', false)
            ->assertDontSee('Minimum order: 10')
            ->assertSee('data-mh-rail="related"', false)
            ->assertSee('/store/tool-shop/product/'.$saw->slug, false)
            ->assertDontSee('Not In Store Hammer');
    }

    /** @return array{0: Company, 1: StorefrontSetting} */
    protected function store(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Hub '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        $setting = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'storefront_theme' => StorefrontThemeRegistry::MARKET_HUB, 'homepage_template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
            'new_customer_delivery_advance_enabled' => false,
        ]);
        app(CompanyContext::class)->set($company);

        return [$company, $setting];
    }

    protected function reseller(Company $company, string $slug, string $storeName): Customer
    {
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Reseller '.$slug, 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => $slug, 'business_name' => $storeName, 'is_active' => true,
        ]);
        $reseller->forceFill(['reseller_store_name' => $storeName])->save();

        return $reseller;
    }

    protected function product(Company $company, string $name, array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return Product::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'sku' => 'HUBC-'.$n, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ...$attributes,
        ]);
    }
}
