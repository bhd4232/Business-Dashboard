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
