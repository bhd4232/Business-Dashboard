<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The "Market Hub" storefront theme (owner request 2026-12-16, docs/storefront-redesign). */
class MarketHubThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        StorefrontThemeRegistry::flushViewCache();
    }

    public function test_the_registry_lists_market_hub_and_resolves_its_layout_and_home(): void
    {
        $this->assertSame('market_hub', StorefrontThemeRegistry::MARKET_HUB);
        $this->assertSame('Market Hub', StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::MARKET_HUB]);
        $this->assertArrayHasKey(StorefrontThemeRegistry::MARKET_HUB_HOME, StorefrontThemeRegistry::templateOptions(StorefrontThemeRegistry::MARKET_HUB));
        $this->assertSame(StorefrontThemeRegistry::MARKET_HUB, StorefrontThemeRegistry::normalizeTheme('market_hub'));
        $this->assertSame(StorefrontThemeRegistry::MARKET_HUB_HOME, StorefrontThemeRegistry::normalizeTemplate(StorefrontThemeRegistry::MARKET_HUB, 'unknown'));
        $this->assertSame('storefront.themes.market-hub.layout', StorefrontThemeRegistry::layoutView(StorefrontThemeRegistry::MARKET_HUB));
        $this->assertSame('storefront.themes.market-hub.home', StorefrontThemeRegistry::homeView(StorefrontThemeRegistry::MARKET_HUB, null));
        $this->assertTrue(view()->exists('storefront.themes.market-hub.layout'));
        $this->assertTrue(view()->exists('storefront.themes.market-hub.home'));

        // Theme page views come from the market-hub folder when present, else the shared default.
        $this->assertSame('storefront.themes.market-hub.partials.product-card', StorefrontThemeRegistry::view(StorefrontThemeRegistry::MARKET_HUB, 'partials.product-card'));
        $this->assertSame('storefront.no-such-page', StorefrontThemeRegistry::view(StorefrontThemeRegistry::MARKET_HUB, 'no-such-page'));

        $spec = StorefrontThemeRegistry::bannerSpec(StorefrontThemeRegistry::MARKET_HUB);
        $this->assertSame([1600, 850], [$spec['desktop']['width'], $spec['desktop']['height']]);
        $this->assertSame([900, 600], [$spec['mobile']['width'], $spec['mobile']['height']]);
    }

    public function test_the_market_hub_colours_are_the_default_until_the_store_picks_its_own(): void
    {
        $this->assertSame('#4B3EC4', StorefrontSetting::themePalettePresetFields('market_hub')['theme_color']);

        [, $setting] = $this->store('palette.example.test');

        // Untouched palette under Market Hub: the design's colours.
        $palette = $setting->fresh()->themePalette();
        $this->assertSame('#4B3EC4', $palette['primary']);
        $this->assertSame('#FFFFFF', $palette['primary_contrast']);
        $this->assertSame('#222127', $palette['secondary']);
        $this->assertSame('#F1352B', $palette['accent']);
        $this->assertSame('#1C1F2A', $palette['dark_surface']);
        $this->assertSame('market_hub', $setting->fresh()->themeDefaultPalettePreset());

        // Another theme with the same untouched palette keeps the old default.
        $setting->forceFill(['storefront_theme' => StorefrontThemeRegistry::BUILT_IN])->save();
        $this->assertSame('#0F766E', $setting->fresh()->themePalette()['primary']);

        // A colour of the store's own wins, and so does a chosen preset.
        $setting->forceFill(['storefront_theme' => StorefrontThemeRegistry::MARKET_HUB, 'theme_color' => '#112233'])->save();
        $this->assertSame('#112233', $setting->fresh()->themePalette()['primary']);
        $this->assertSame('#0F172A', $setting->fresh()->themePalette()['secondary']);

        $setting->forceFill(['theme_color' => '#0F766E', 'theme_palette_preset' => 'emerald'])->save();
        $this->assertNull($setting->fresh()->themeDefaultPalettePreset());
        $this->assertSame('#0F766E', $setting->fresh()->themePalette()['primary']);
    }

    public function test_the_company_home_renders_in_the_market_hub_layout(): void
    {
        [$company, $setting] = $this->store('hub-home.example.test');
        $setting->forceFill([
            'marketplace_utility_bar_enabled' => true,
            'marketplace_utility_bar_text' => 'Company Hub Announcement',
            'marketplace_campaign_heading' => 'Company Hub Campaign',
            'marketplace_trust_items' => [['icon' => 'truck', 'title' => 'Nationwide Hub Delivery']],
            'phone_number' => '01700000001',
        ])->save();
        $category = Category::query()->create(['company_id' => $company->getKey(), 'name' => 'Hub Gadgets', 'slug' => 'hub-gadgets', 'is_active' => true]);
        $this->product($company, 'Hub Speaker', ['category_id' => $category->getKey(), 'price' => 1000, 'sale_price' => 850]);

        $this->get('http://hub-home.example.test/')
            ->assertOk()
            ->assertSee('data-storefront-theme="market_hub"', false)
            ->assertSee('data-mh-layout="market-hub"', false)
            ->assertSee('data-mh-store="company"', false)
            ->assertSee('data-mh-header', false)
            ->assertSee('data-mh-announcement', false)
            ->assertSee('Company Hub Announcement')
            ->assertSee('data-mh-cta', false)
            ->assertSee('Company Hub Campaign')
            ->assertSee('data-mh-trust', false)
            ->assertSee('Nationwide Hub Delivery')
            ->assertSee('data-mh-footer="company"', false)
            ->assertSee('data-mh-categories', false)
            ->assertSee('Hub Gadgets')
            ->assertSee('data-mh-product-card', false)
            ->assertSee('Hub Speaker')
            ->assertSee('data-quick-add-form', false)
            ->assertSee('15% off')
            ->assertSee('tel:01700000001', false)
            ->assertSee('--storefront-brand: #4B3EC4', false)
            ->assertDontSee('data-reseller-footer', false);

        // Every other page of the theme uses the same layout (the default catalog view inside it).
        $this->get('http://hub-home.example.test/products')
            ->assertOk()
            ->assertSee('data-mh-layout="market-hub"', false)
            ->assertSee('Hub Speaker');
    }

    public function test_a_reseller_store_shows_the_reseller_and_never_the_company_announcement(): void
    {
        [$company, $setting] = $this->store('hub-reseller.example.test');
        $setting->forceFill([
            'marketplace_utility_bar_enabled' => true,
            'marketplace_utility_bar_text' => 'Company Hub Announcement',
            'marketplace_campaign_heading' => 'Company Hub Campaign',
            'phone_number' => '01700000001',
        ])->save();

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Hub Reseller', 'phone' => '01910001111',
            'reseller_status' => 'approved', 'reseller_slug' => 'hub-shop', 'business_name' => 'Hub Shop',
            'is_active' => true,
        ]);
        $reseller->forceFill(['reseller_store_name' => 'Rina Hub Store', 'reseller_brand_color' => '#AA2200', 'reseller_whatsapp' => '01822222222', 'reseller_phone' => '01822222222'])->save();
        $product = $this->product($company, 'Reseller Hub Lamp');
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        $response = $this->get('http://hub-reseller.example.test/store/hub-shop')
            ->assertOk()
            ->assertSee('data-mh-layout="market-hub"', false)
            ->assertSee('data-mh-store="reseller"', false)
            ->assertSee('Rina Hub Store')
            ->assertSee('--storefront-brand: #AA2200', false)
            ->assertSee('data-mh-footer="reseller"', false)
            ->assertSee('data-reseller-footer="own"', false)
            ->assertSee('https://wa.me/01822222222', false)
            ->assertSee('tel:01822222222', false)
            ->assertSee('Reseller Hub Lamp')
            ->assertDontSee('data-mh-announcement', false)
            ->assertDontSee('Company Hub Announcement')
            ->assertDontSee('Company Hub Campaign')
            ->assertDontSee('tel:01700000001', false);

        $this->assertStringContainsString('/store/hub-shop/products', $response->getContent());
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

    protected function product(Company $company, string $name, array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return Product::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'sku' => 'HUB-'.$n, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ...$attributes,
        ]);
    }
}
