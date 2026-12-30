<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\MyStore;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\ResellerStoreSetup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Owner request 2026-11-07: a reseller decorates their own store (header, footer, banner, colour). */
class ResellerStoreLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_up_states_are_none_partial_or_done(): void
    {
        [, $reseller] = $this->shop('look-states.example.test');

        $this->assertSame(['header' => 'none', 'footer' => 'none', 'look' => 'none'], ResellerStoreSetup::states($reseller));

        $reseller->forceFill(['reseller_store_name' => 'My Shop', 'reseller_facebook' => 'https://facebook.com/x', 'reseller_welcome_text' => 'Hi'])->save();
        $this->assertSame(['header' => 'partial', 'footer' => 'partial', 'look' => 'partial'], ResellerStoreSetup::states($reseller->fresh()));

        $reseller->forceFill(['reseller_logo' => 'l.png', 'reseller_about' => 'About', 'reseller_phone' => '01711111111', 'reseller_banner_image' => 'b.png', 'reseller_brand_color' => '#112233'])->save();
        $this->assertSame(['header' => 'done', 'footer' => 'done', 'look' => 'done'], ResellerStoreSetup::states($reseller->fresh()));
        $this->assertTrue(ResellerStoreSetup::allDone($reseller->fresh()));
    }

    public function test_choosing_the_theme_colour_on_purpose_counts_as_a_chosen_colour(): void
    {
        [, $reseller] = $this->shop('look-theme-colour.example.test');
        $reseller->forceFill(['reseller_banner_image' => 'b.png', 'reseller_welcome_text' => 'Hi', 'reseller_brand_color' => null])->save();

        $this->assertSame('partial', ResellerStoreSetup::states($reseller->fresh())['look']);

        $reseller->forceFill(['reseller_color_mode' => 'theme'])->save();
        $this->assertSame('done', ResellerStoreSetup::states($reseller->fresh())['look']);
    }

    public function test_the_reminder_comes_back_after_a_day_of_later(): void
    {
        [$company, $reseller] = $this->shop('look-remind.example.test');

        $this->assertTrue(ResellerStoreSetup::reminderDue($reseller));
        $this->assertStringContainsString('data-reseller-setup-reminder', $this->dashboard($company, $reseller)->html());

        $this->dashboard($company, $reseller)->call('snoozeStoreSetup');
        $this->assertFalse(ResellerStoreSetup::reminderDue($reseller->fresh()));
        $this->assertStringNotContainsString('data-reseller-setup-reminder', $this->dashboard($company, $reseller->fresh())->html());

        $this->travel(25)->hours();
        $this->assertTrue(ResellerStoreSetup::reminderDue($reseller->fresh()));
    }

    public function test_the_dashboard_marks_steps_green_yellow_and_red(): void
    {
        [$company, $reseller] = $this->shop('look-colors.example.test');
        $reseller->forceFill(['reseller_store_name' => 'My Shop', 'reseller_about' => 'About'])->save();

        $html = $this->dashboard($company, $reseller->fresh())->html();

        $this->assertMatchesRegularExpression('/data-first-step="store-name"[^>]*data-state="done"/', $html);
        $this->assertMatchesRegularExpression('/data-first-step="header"[^>]*data-state="partial"/', $html);
        $this->assertMatchesRegularExpression('/data-first-step="footer"[^>]*data-state="partial"/', $html);
        $this->assertMatchesRegularExpression('/data-first-step="look"[^>]*data-state="none"/', $html);
    }

    public function test_my_store_saves_the_look_and_footer_fields_and_drops_a_bad_colour(): void
    {
        [$company, $reseller] = $this->shop('look-save.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm([
                'reseller_welcome_text' => ' Welcome! ', 'reseller_brand_color' => '#aa2200', 'reseller_about' => 'We sell phones.',
                'reseller_whatsapp' => '01711111111', 'reseller_phone' => '', 'reseller_facebook' => 'https://facebook.com/shop',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame('Welcome!', $fresh->reseller_welcome_text);
        $this->assertSame('#AA2200', $fresh->reseller_brand_color);
        $this->assertSame('We sell phones.', $fresh->reseller_about);
        $this->assertNull($fresh->reseller_phone);
        $this->assertSame('https://facebook.com/shop', $fresh->reseller_facebook);
        $this->assertNull(ResellerStoreSetup::color('red; background:url(x)'));
    }

    public function test_a_store_without_a_footer_shows_a_default_with_its_own_pages_and_never_the_companys(): void
    {
        [$company, $reseller] = $this->shop('look-footer-default.example.test');
        $this->pick($reseller, $this->product($company, 'Footer Product'));
        StorefrontSetting::query()->where('company_id', $company->getKey())->update(['footer_blocks' => [['type' => 'brand_about', 'data' => ['text' => 'Company Own Footer Text']]]]);

        $response = $this->get('http://look-footer-default.example.test/store/look-shop/products')->assertOk();

        // The store's own About / Privacy / Contact pages are real links even before the footer is filled in.
        $response->assertSee('data-reseller-footer="default"', false)
            ->assertSee('data-reseller-footer-page', false)
            ->assertSee('data-reseller-footer-placeholder', false)
            ->assertDontSee('Company Own Footer Text')
            ->assertDontSee('Our other brands');
        $this->assertStringNotContainsString('wa.me', $response->getContent());
    }

    public function test_a_store_with_a_footer_shows_the_resellers_own_details(): void
    {
        [$company, $reseller] = $this->shop('look-footer-own.example.test');
        $this->pick($reseller, $this->product($company, 'Footer Product'));
        $reseller->forceFill(['reseller_about' => 'Reseller About Text', 'reseller_whatsapp' => '+880 1711-111111', 'reseller_phone' => '01822222222', 'reseller_facebook' => 'https://facebook.com/myshop'])->save();

        $this->get('http://look-footer-own.example.test/store/look-shop/products')->assertOk()
            ->assertSee('data-reseller-footer="own"', false)
            ->assertSee('Reseller About Text')
            ->assertSee('https://wa.me/8801711111111', false)
            ->assertSee('tel:01822222222', false)
            ->assertSee('https://facebook.com/myshop', false)
            ->assertDontSee('data-reseller-footer-placeholder', false);
    }

    public function test_banner_welcome_text_and_colour_show_in_the_store_only(): void
    {
        [$company, $reseller] = $this->shop('look-banner.example.test');
        $this->pick($reseller, $this->product($company, 'Banner Product'));
        $reseller->forceFill(['reseller_welcome_text' => 'Welcome to my shop', 'reseller_brand_color' => '#AA2200'])->save();

        $this->get('http://look-banner.example.test/store/look-shop/products')->assertOk()
            ->assertSee('data-reseller-banner', false)
            ->assertSee('Welcome to my shop')
            ->assertSee('--storefront-brand: #AA2200', false);

        // Not on a search, and never on the main store.
        $this->get('http://look-banner.example.test/store/look-shop/products?q=Banner')->assertOk()->assertDontSee('data-reseller-banner', false);
        $this->get('http://look-banner.example.test/products')->assertOk()->assertDontSee('Welcome to my shop')->assertDontSee('#AA2200', false);
    }

    public function test_a_resellers_pixels_and_link_preview_apply_to_their_own_store_only(): void
    {
        [$company, $reseller] = $this->shop('look-pixels.example.test');
        $this->pick($reseller, $this->product($company, 'Lamp'));
        $this->asPortal($company, $reseller);

        // Only an id of the right shape is taken: it goes into a script.
        Livewire::test(MyStore::class)
            ->fillForm(['reseller_meta_pixel_id' => "1');alert(1)//", 'reseller_ga_measurement_id' => 'UA-12', 'reseller_tiktok_pixel_id' => 'x<y'])
            ->call('save')
            ->assertHasFormErrors(['reseller_meta_pixel_id', 'reseller_ga_measurement_id', 'reseller_tiktok_pixel_id']);

        Livewire::test(MyStore::class)
            ->fillForm([
                'reseller_meta_pixel_id' => ' 123456789012345 ', 'reseller_ga_measurement_id' => 'G-ABC123XYZ', 'reseller_tiktok_pixel_id' => 'C4ABCDEF1234567890',
                'reseller_share_text' => 'Gadgets from Look Shop',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $reseller->refresh()->forceFill(['reseller_share_image' => 'share.png'])->save();
        $this->assertSame('123456789012345', $reseller->reseller_meta_pixel_id);
        auth('customer')->logout();

        $this->get('http://look-pixels.example.test/store/look-shop')->assertOk()
            ->assertSee("fbq('init', '123456789012345')", false)
            ->assertSee('gtag/js?id=G-ABC123XYZ', false)
            ->assertSee("ttq.load('C4ABCDEF1234567890')", false)
            ->assertSee('property="og:description" content="Gadgets from Look Shop"', false)
            ->assertSee('share.png', false);

        $this->get('http://look-pixels.example.test/products')->assertOk()
            ->assertDontSee('123456789012345', false)->assertDontSee('G-ABC123XYZ', false)->assertDontSee('C4ABCDEF1234567890', false);
    }

    protected function shop(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Look '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false]);
        app(CompanyContext::class)->set($company);

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Look Reseller', 'phone' => '01910001111',
            'reseller_status' => 'approved', 'reseller_slug' => 'look-shop', 'business_name' => 'Look Shop', 'is_active' => true,
        ]);

        return [$company, $reseller];
    }

    protected function product(Company $company, string $name): Product
    {
        static $n = 0;
        $n++;

        return Product::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'sku' => 'LOOK-'.$n, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    protected function pick(Customer $reseller, Product $product): void
    {
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
    }

    protected function asPortal(Company $company, Customer $reseller): void
    {
        app(CompanyContext::class)->set($company->fresh());
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller, 'customer');
    }

    protected function dashboard(Company $company, Customer $reseller): Testable
    {
        $this->asPortal($company, $reseller);

        return Livewire::test(Dashboard::class);
    }

    /** SEC-01 / SEC-05: a reseller is an outside account, so the logo takes no SVG or GIF. */
    public function test_a_reseller_logo_must_be_a_jpeg_png_or_webp(): void
    {
        [$company, $reseller] = $this->shop('logo-type.example.test');
        $this->asPortal($company, $reseller);

        $svg = UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>',
        );

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_logo' => $svg])
            ->call('save')
            ->assertHasFormErrors(['reseller_logo']);

        $this->assertNull($reseller->fresh()->reseller_logo);
    }

    public function test_a_banner_is_kept_wide_enough_for_a_large_screen_and_a_logo_small(): void
    {
        Storage::fake('public');
        [$company, $reseller] = $this->shop('banner-size.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm([
                'reseller_banner_image' => UploadedFile::fake()->image('banner.png', 3000, 1000),
                'reseller_logo' => UploadedFile::fake()->image('logo.png', 3000, 1000),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $width = fn (string $path): int => getimagesizefromstring(Storage::disk('public')->get($path))[0];
        $this->assertSame(1600, $width($reseller->fresh()->reseller_banner_image));
        $this->assertSame(800, $width($reseller->fresh()->reseller_logo));
    }
}
