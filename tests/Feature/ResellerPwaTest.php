<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Support\ResellerPwa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner request 2026-12-17: the reseller portal installs as an app from the browser (Chrome's "Install app"),
 * without Capacitor. The manifest, icons and service worker answer on the portal host only, for that company.
 */
class ResellerPwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_the_manifest_describes_the_portal_of_the_company_whose_host_asked(): void
    {
        [$company] = $this->portal('pwa-one.example.test', '#0F766E');

        $response = $this->get('http://reseller.pwa-one.example.test/portal/manifest.webmanifest')->assertOk();

        $this->assertStringContainsString('application/manifest+json', (string) $response->headers->get('Content-Type'));

        $manifest = $response->json();
        $this->assertSame($company->name, $manifest['name']);
        $this->assertSame('/portal/dashboard?source=app', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        // The whole host: everything outside the portal already redirects into it (RestrictPortalHosts).
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('#0F766E', $manifest['theme_color']);
        $this->assertLessThanOrEqual(12, mb_strlen($manifest['short_name']));

        $icons = collect($manifest['icons']);
        $this->assertTrue($icons->contains(fn (array $icon): bool => $icon['sizes'] === '192x192' && $icon['purpose'] === 'any'));
        $this->assertTrue($icons->contains(fn (array $icon): bool => $icon['sizes'] === '512x512' && $icon['purpose'] === 'any'));
        $this->assertTrue($icons->contains(fn (array $icon): bool => $icon['sizes'] === '512x512' && $icon['purpose'] === 'maskable'));
        $icons->each(fn (array $icon) => $this->get('http://reseller.pwa-one.example.test'.$icon['src'])->assertOk());
    }

    public function test_each_company_gets_its_own_name_and_colour(): void
    {
        $this->portal('pwa-a.example.test', '#B91C1C');
        $this->portal('pwa-b.example.test', '#1D4ED8');

        $this->assertSame('#B91C1C', $this->get('http://reseller.pwa-a.example.test/portal/manifest.webmanifest')->json('theme_color'));
        $this->assertSame('#1D4ED8', $this->get('http://reseller.pwa-b.example.test/portal/manifest.webmanifest')->json('theme_color'));
        $this->assertNotSame(
            $this->get('http://reseller.pwa-a.example.test/portal/manifest.webmanifest')->json('name'),
            $this->get('http://reseller.pwa-b.example.test/portal/manifest.webmanifest')->json('name'),
        );
    }

    public function test_the_shop_host_has_no_portal_app(): void
    {
        $this->portal('pwa-shop.example.test');

        $this->get('http://pwa-shop.example.test/portal/manifest.webmanifest')->assertNotFound();
        $this->get('http://pwa-shop.example.test/portal/sw.js')->assertNotFound();
    }

    public function test_the_service_worker_controls_the_host_and_keeps_nothing_on_the_phone(): void
    {
        $this->portal('pwa-sw.example.test');

        $response = $this->get('http://reseller.pwa-sw.example.test/portal/sw.js')->assertOk();

        $this->assertStringContainsString('javascript', (string) $response->headers->get('Content-Type'));
        $this->assertSame('/', $response->headers->get('Service-Worker-Allowed'));
        $body = $response->getContent();
        $this->assertStringContainsString("addEventListener('fetch'", $body);
        // Every page of the portal is private to the signed-in reseller: nothing may be stored.
        $this->assertStringNotContainsString('caches.', $body);
        $this->assertStringNotContainsString('cache.put', $body);
        $this->assertStringContainsString('No internet connection', $body);
    }

    public function test_the_service_worker_says_it_in_the_language_of_the_visitor(): void
    {
        $this->portal('pwa-bn.example.test');

        $body = $this->get('http://reseller.pwa-bn.example.test/portal/sw.js?lang=bn')->getContent();

        $this->assertStringContainsString(json_decode('"'.'\u0987\u09a8\u09cd\u099f\u09be\u09b0\u09a8\u09c7\u099f'.'"'), $body);
    }

    public function test_the_icons_are_real_png_files_in_the_sizes_the_manifest_promises(): void
    {
        $this->portal('pwa-icons.example.test', '#0F766E');

        // 180 is the iPhone's own home-screen icon size (apple-touch-icon); the manifest lists the other three.
        foreach (['180' => 180, '192' => 192, '512' => 512, 'maskable' => 512] as $variant => $pixels) {
            $response = $this->get("http://reseller.pwa-icons.example.test/portal/pwa/icon-{$variant}.png")->assertOk();
            $this->assertSame('image/png', $response->headers->get('Content-Type'));

            $info = getimagesizefromstring($response->getContent());
            $this->assertSame([$pixels, $pixels], [$info[0], $info[1]], "icon {$variant}");
            $this->assertSame('image/png', $info['mime']);
        }

        // Nothing else is an icon.
        $this->get('http://reseller.pwa-icons.example.test/portal/pwa/icon-300.png')->assertNotFound();
    }

    public function test_without_a_logo_the_icon_is_a_bag_in_the_stores_colour(): void
    {
        $this->portal('pwa-bag.example.test', '#0F766E');

        $icon = imagecreatefromstring($this->get('http://reseller.pwa-bag.example.test/portal/pwa/icon-512.png')->getContent());

        // The corner is the store's colour; the middle of the bag is the glyph colour (white on this dark colour).
        $this->assertSame(0x0F766E, imagecolorat($icon, 5, 5) & 0xFFFFFF);
        $this->assertSame(0xFFFFFF, imagecolorat($icon, 256, 330) & 0xFFFFFF);
    }

    public function test_with_a_logo_the_icon_is_the_logo_on_white(): void
    {
        Storage::fake('public');
        [$company] = $this->portal('pwa-logo.example.test', '#0F766E');

        $logo = imagecreatetruecolor(120, 60);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 220, 20, 20));
        ob_start();
        imagepng($logo);
        $bytes = (string) ob_get_clean();

        $company->forceFill(['logo' => app(CompanyStorageService::class)->putPublic($company, 'company', 'logo.png', $bytes)])->save();
        Cache::flush();

        $icon = imagecreatefromstring($this->get('http://reseller.pwa-logo.example.test/portal/pwa/icon-512.png')->getContent());

        $this->assertSame(0xFFFFFF, imagecolorat($icon, 5, 5) & 0xFFFFFF, 'white around the logo');
        $this->assertSame(0xDC1414, imagecolorat($icon, 256, 256) & 0xFFFFFF, 'the logo in the middle');
    }

    public function test_the_portal_pages_carry_the_app_tags_the_install_card_and_the_script(): void
    {
        [$company, $reseller] = $this->portal('pwa-pages.example.test', '#0F766E');

        $login = $this->get('http://reseller.pwa-pages.example.test/portal/login')->assertOk();
        $login->assertSee('rel="manifest"', false)
            ->assertSee('/portal/manifest.webmanifest', false)
            ->assertSee('name="theme-color" content="#0F766E"', false)
            ->assertSee('rel="apple-touch-icon" sizes="180x180"', false)
            ->assertSee('/portal/pwa/icon-180.png', false)
            ->assertSee('sw.js', false)
            ->assertSee('data-pwa-install', false);

        $this->actingAs($reseller, 'customer');
        $dashboard = $this->get('http://reseller.pwa-pages.example.test/portal/dashboard')->assertOk();
        $dashboard->assertSee('<div data-pwa-card', false)->assertSee('data-pwa-dismiss', false)->assertSee('data-pwa-tip="ios"', false)->assertSee('data-pwa-tip="ios-app"', false);
        // The steps are in the ⓘ (the tooltip), not printed as a line of text on the page.
        $dashboard->assertSee(__('On iPhone, use Safari: press the Share button (the square with an arrow, or under the three-dot menu), choose Add to Home Screen, keep Open as Web App on, then press Add. Open the portal from your home screen and sign in once more there.'), false);
        $dashboard->assertSee(__('This page is open inside another app (Facebook, Messenger, Instagram and the like), which cannot add it to your home screen. Press the menu there (the three dots or the compass icon), choose Open in Safari, then press Share and Add to Home Screen.'), false);
        // The notification bell is on the same page (owner request 2026-12-17).
        $dashboard->assertSee('database-notifications', false);

        // Other pages carry the tags but not the card.
        $orders = $this->get('http://reseller.pwa-pages.example.test/portal/orders')->assertOk();
        $orders->assertSee('rel="manifest"', false)->assertDontSee('<div data-pwa-card', false);

        $this->assertSame('approved', $reseller->fresh()->reseller_status);
        $this->assertNotNull($company);
    }

    public function test_the_landing_page_can_install_too(): void
    {
        $this->portal('pwa-landing.example.test');

        $this->get('http://reseller.pwa-landing.example.test/')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('data-pwa-install', false)
            ->assertSee('sw.js', false);
    }

    public function test_the_helper_gives_a_short_name_and_a_default_colour(): void
    {
        $company = Company::query()->create([
            'name' => 'A Rather Long Company Name', 'slug' => 'long-name', 'invoice_prefix' => 'LNG', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);

        $this->assertSame('A Rather Lon', ResellerPwa::shortName($company));
        $this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', ResellerPwa::themeColor($company));
        $this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', ResellerPwa::themeColor(null));
    }

    /** @return array{0: Company, 1: Customer} */
    protected function portal(string $domain, ?string $color = '#0F766E'): array
    {
        $company = Company::query()->create([
            'name' => 'Pwa '.Str::before($domain, '.'), 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();

        if ($color !== null) {
            StorefrontSetting::query()->create([
                'company_id' => $company->getKey(), 'theme_color' => $color, 'is_published' => true,
                'new_customer_delivery_advance_enabled' => false,
            ]);
        }

        app(CompanyContext::class)->set($company);

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Pwa Reseller', 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => 'shop-'.Str::lower(Str::random(6)), 'business_name' => 'Pwa Shop',
            'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);

        return [$company, $reseller];
    }
}
