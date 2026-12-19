<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Requests of the ZamZam Gadget Next.js site (2026-12-18): Bangla product search, `updated_at` on product cards for
 * the sitemap, the default share picture and the Meta Pixel settings the website's browser code needs.
 */
class StorefrontApiGadgetSiteRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $setting;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'ZamZam Gadget',
            'slug' => 'zamzam-gadget',
            'invoice_prefix' => 'ZZG',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        $this->setting = StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        [, $this->token] = CompanyApiKey::generate($this->company);
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_bangla_search_finds_the_product_by_its_bangla_name(): void
    {
        $this->product('Rechargeable Fan', 'FAN-1', ['translations' => ['name' => ['bn' => 'রিচার্জেবল ফ্যান']]]);
        $this->product('Power Bank', 'PB-1');

        $this->assertSame(['FAN-1'], array_column($this->api('products?q=ফ্যান')->assertOk()->json('data'), 'sku'));
        $this->assertSame(['FAN-1'], array_column($this->api('products?q=Fan')->assertOk()->json('data'), 'sku'));
    }

    public function test_product_cards_carry_when_the_product_was_last_saved(): void
    {
        $this->travelTo(now()->subDay());
        $product = $this->product('Power Bank', 'PB-1');
        $this->travelBack();
        $product->update(['price' => 900]);

        $card = $this->api('products')->assertOk()->json('data.0');

        $this->assertSame($product->fresh()->updated_at->toIso8601String(), $card['updated_at']);
        $this->assertNotSame($card['created_at'], $card['updated_at']);
    }

    public function test_the_site_sends_the_share_picture_once_uploaded(): void
    {
        $this->assertNull($this->api('site')->assertOk()->json('data.seo.og_image_url'));

        $this->setting->update(['og_image' => 'share-home.webp']);

        $url = $this->api('site')->assertOk()->json('data.seo.og_image_url');
        $this->assertIsString($url);
        $this->assertStringContainsString('share-home.webp', $url);
    }

    public function test_the_site_sends_the_browser_pixel_settings_but_never_a_token(): void
    {
        $this->assertFalse($this->api('site')->assertOk()->json('data.tracking.meta.browser_enabled'));

        $this->setting->update([
            'meta_tracking_enabled' => true,
            'meta_browser_tracking_enabled' => true,
            'meta_capi_enabled' => true,
            'meta_pixel_id' => '123456789012',
            'meta_tracking_credentials' => ['access_token' => 'secret-capi-token'],
            'meta_browser_events' => ['PageView', 'Purchase'],
            'meta_consent_required' => true,
            'meta_consent_message' => 'We use cookies.',
        ]);

        $response = $this->api('site')->assertOk();
        $meta = $response->json('data.tracking.meta');

        $this->assertTrue($meta['browser_enabled']);
        $this->assertSame(['123456789012'], $meta['pixel_ids']);
        $this->assertSame(['PageView', 'Purchase'], $meta['browser_events']);
        $this->assertTrue($meta['server_events_enabled']);
        $this->assertTrue($meta['consent_required']);
        $this->assertSame('We use cookies.', $meta['consent_message']);
        $this->assertStringNotContainsString('secret-capi-token', $response->getContent());
    }

    public function test_brands_are_listed_from_the_products_with_the_owners_top_brands_first(): void
    {
        $this->product('Fan A', 'A-1', ['brand' => 'Xiaomi']);
        $this->product('Fan B', 'A-2', ['brand' => ' xiaomi ']);
        $this->product('Earbuds', 'B-1', ['brand' => 'Anker']);
        $this->product('Watch', 'C-1', ['brand' => 'Baseus']);
        $this->product('Hidden', 'D-1', ['brand' => 'Hoco', 'is_active' => false]);
        $this->product('No brand', 'E-1');

        $this->setting->update(['brand_logos' => [
            ['brand' => 'Baseus', 'logo' => 'baseus.png'],
            ['brand' => 'Hoco', 'logo' => 'hoco.png'],
            ['brand' => 'Xiaomi', 'logo' => null],
        ]]);

        $brands = $this->api('brands')->assertOk()->json('data');

        $this->assertSame(['Baseus', 'Xiaomi', 'Anker'], array_column($brands, 'name'), 'Top brands in the owner\'s order, then the rest; a brand with no visible product is left out.');
        $this->assertSame([1, 2, 1], array_column($brands, 'products_count'));
        $this->assertSame([true, true, false], array_column($brands, 'featured'));
        $this->assertSame('xiaomi', $brands[1]['slug']);
        $this->assertStringContainsString('baseus.png', (string) $brands[0]['logo_url']);
        $this->assertNull($brands[1]['logo_url']);

        $this->assertSame(['Baseus', 'Xiaomi'], array_column($this->api('brands?featured=1')->json('data'), 'name'));

        // The product filter takes the slug from the list as well as the name.
        $skus = array_column($this->api('products?brand=xiaomi')->assertOk()->json('data'), 'sku');
        sort($skus);
        $this->assertSame(['A-1', 'A-2'], $skus);
        $this->assertSame(['B-1'], array_column($this->api('products?brand=Anker')->json('data'), 'sku'));
    }

    public function test_trust_items_carry_a_website_icon_and_their_bangla_text(): void
    {
        $this->setting->update(['marketplace_trust_items' => [
            ['icon' => 'truck', 'website_icon' => 'sf-shippingbox', 'title' => 'Fast delivery', 'subtitle' => 'All over Bangladesh',
                'translations' => ['title' => ['bn' => 'দ্রুত ডেলিভারি'], 'subtitle' => ['bn' => 'সারা বাংলাদেশে']]],
            ['icon' => 'lock', 'website_icon' => 'not an icon', 'title' => 'Secure payment'],
        ]]);

        $bangla = $this->api('site?lang=bn')->assertOk()->json('data.trust_items');
        $this->assertSame('দ্রুত ডেলিভারি', $bangla[0]['title']);
        $this->assertSame('সারা বাংলাদেশে', $bangla[0]['subtitle']);
        $this->assertSame('sf-shippingbox', $bangla[0]['website_icon']);
        $this->assertSame('truck', $bangla[0]['icon']);
        $this->assertSame('Secure payment', $bangla[1]['title'], 'No Bangla version: the English text.');
        $this->assertNull($bangla[1]['website_icon']);

        $this->assertSame('Fast delivery', $this->api('site?lang=en')->json('data.trust_items.0.title'));
    }

    public function test_the_owners_menu_design_home_and_footer_texts_come_in_bangla_for_a_bangla_visitor(): void
    {
        $this->setting->update([
            'header_menu' => [
                ['label' => 'Offers', 'type' => 'offers', 'translations' => ['label' => ['bn' => 'অফার']]],
                ['label' => 'Shop', 'type' => 'shop'],
            ],
            'site_design' => [
                'header' => ['tagline' => 'Gadgets for everyone', 'translations' => ['tagline' => ['bn' => 'সবার জন্য গ্যাজেট']]],
                'topbar' => ['links' => [['label' => 'Track order', 'type' => 'custom', 'url' => '/track', 'translations' => ['label' => ['bn' => 'অর্ডার ট্র্যাক']]]]],
            ],
            'home_sections' => [
                ['type' => 'text', 'data' => ['heading' => 'Why us', 'body' => 'We care.', 'translations' => ['heading' => ['bn' => 'কেন আমরা']]]],
            ],
            'footer_blocks' => [
                ['type' => 'custom_text', 'data' => ['heading' => 'About', 'text' => 'Since 2010.', 'translations' => ['heading' => ['bn' => 'আমাদের কথা'], 'text' => ['bn' => '২০১০ থেকে।']]]],
            ],
        ]);

        $bangla = $this->api('site?lang=bn')->assertOk()->json('data');
        $this->assertSame(['অফার', 'Shop'], array_column($bangla['menus']['header'], 'label'), 'No Bangla version: the English label.');
        $this->assertSame('সবার জন্য গ্যাজেট', $bangla['design']['header']['tagline']);
        $this->assertSame('অর্ডার ট্র্যাক', $bangla['design']['topbar']['links'][0]['label']);
        $text = collect($bangla['home_sections'])->firstWhere('type', 'text')['data'];
        $this->assertSame('কেন আমরা', $text['heading']);
        $this->assertSame('We care.', $text['body']);
        $this->assertArrayNotHasKey('translations', $text, 'The response shape stays the same.');
        $footer = collect($bangla['footer_blocks'])->firstWhere('type', 'custom_text')['data'];
        $this->assertSame('আমাদের কথা', $footer['heading']);
        $this->assertSame('২০১০ থেকে।', $footer['text']);

        $english = $this->api('site?lang=en')->assertOk()->json('data');
        $this->assertSame('Offers', $english['menus']['header'][0]['label']);
        $this->assertSame('Gadgets for everyone', $english['design']['header']['tagline']);
        $this->assertSame('Why us', collect($english['home_sections'])->firstWhere('type', 'text')['data']['heading']);
        $this->assertSame('About', collect($english['footer_blocks'])->firstWhere('type', 'custom_text')['data']['heading']);
        $this->assertArrayNotHasKey('translations', $english['design']['header']);
    }

    public function test_a_variation_shows_its_bangla_name_to_a_bangla_visitor(): void
    {
        $product = $this->product('T-Shirt', 'TS-1', ['has_variants' => true]);
        $product->variants()->create(['options' => ['Size' => 'M'], 'sku' => 'TS-1-M', 'stock' => 5, 'translations' => ['label' => ['bn' => 'সাইজ: M']]]);
        $product->variants()->create(['options' => ['Size' => 'L'], 'sku' => 'TS-1-L', 'stock' => 5]);

        $bangla = $this->api('products/'.$product->slug.'?lang=bn')->assertOk()->json('data.variants');
        $this->assertSame(['সাইজ: M', 'Size: L'], array_column($bangla, 'label'));
        $this->assertSame(['Size: M', 'Size: L'], array_column($this->api('products/'.$product->slug.'?lang=en')->json('data.variants'), 'label'));
    }

    protected function api(string $path): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/'.$path, ['Authorization' => 'Bearer '.$this->token]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function product(string $name, string $sku, array $attributes = []): Product
    {
        return Product::query()->create($attributes + [
            'name' => $name,
            'sku' => $sku,
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => 20,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }
}
