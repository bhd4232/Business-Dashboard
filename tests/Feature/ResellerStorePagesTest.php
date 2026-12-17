<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Filament\Reseller\Pages\MyStore;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-12-10: a reseller's store has its own footer links and its own About us, Privacy policy and
 * Contact us pages, filled with the reseller's company details and never the company's.
 */
class ResellerStorePagesTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->company = Company::query()->create([
            'name' => 'ZamZam Intl', 'slug' => 'zz', 'domain' => 'zz.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'ZZ', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'meta_title' => 'ZamZam Intl Wholesale',
            'footer_blocks' => [['type' => 'quick_links', 'data' => ['title' => 'Quick', 'links' => [['label' => 'ZamZam Own Link', 'url' => 'https://zamzamint.com/x']]]]],
        ]);
        app(CompanyContext::class)->set($this->company);
        StorefrontPage::query()->create(['company_id' => $this->company->getKey(), 'title' => 'Privacy Policy', 'slug' => 'privacy-policy', 'content' => 'ZamZam company privacy text', 'is_published' => true]);
        StorefrontPage::query()->create(['company_id' => $this->company->getKey(), 'title' => 'Terms', 'slug' => 'terms', 'content' => 'ZamZam terms text', 'is_published' => true]);

        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Alice Owner', 'phone' => '01920000001', 'reseller_status' => 'approved',
            'reseller_slug' => 'alice-shop', 'reseller_subdomain' => 'alice', 'business_name' => 'Alice Shop', 'is_active' => true,
            'reseller_company_name' => 'Alice Trading Ltd', 'reseller_company_address' => "12 Lake Road\nKhulna", 'reseller_company_email' => 'hello@alice.test',
            'reseller_company_license' => 'TL-99', 'reseller_phone' => '01811111111', 'reseller_about' => 'We sell phones.',
        ]);
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Pages Item', 'sku' => 'PG1', 'price' => 600, 'sale_price' => 600,
            'cost_price' => 300, 'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
    }

    public function test_the_footer_links_are_the_stores_own_and_never_the_companys(): void
    {
        $response = $this->get('http://alice.zz.example.test/products')->assertOk();

        $response->assertSee('href="http://alice.zz.example.test/pages/about-us"', false)
            ->assertSee('href="http://alice.zz.example.test/pages/privacy-policy"', false)
            ->assertSee('href="http://alice.zz.example.test/contact"', false)
            ->assertDontSee('ZamZam Own Link');
        $this->assertStringNotContainsString('zamzamint.com', $response->getContent());
    }

    public function test_the_path_store_footer_links_stay_inside_the_store(): void
    {
        $this->get('http://zz.example.test/store/alice-shop/products')->assertOk()
            ->assertSee('href="http://zz.example.test/store/alice-shop/pages/about-us"', false)
            ->assertSee('href="http://zz.example.test/store/alice-shop/pages/privacy-policy"', false)
            ->assertSee('href="http://zz.example.test/store/alice-shop/contact"', false);

        $this->get('http://zz.example.test/store/alice-shop/pages/privacy-policy')->assertOk()->assertSee('Alice Trading Ltd');
    }

    public function test_the_privacy_page_carries_the_resellers_company_details_not_the_companys_text(): void
    {
        $this->get('http://alice.zz.example.test/pages/privacy-policy')->assertOk()
            ->assertSee('Alice Trading Ltd')
            ->assertSee('12 Lake Road')
            ->assertSee('hello@alice.test')
            ->assertSee('TL-99')
            ->assertSee('01811111111')
            ->assertDontSee('ZamZam company privacy text')
            ->assertDontSee('ZamZam Intl');
    }

    public function test_the_about_page_shows_the_resellers_about_text_and_details(): void
    {
        $this->get('http://alice.zz.example.test/pages/about-us')->assertOk()
            ->assertSee('We sell phones.')
            ->assertSee('Alice Trading Ltd')
            ->assertDontSee('ZamZam Intl');
    }

    public function test_the_contact_page_shows_the_resellers_details_only(): void
    {
        $this->company->storefrontSetting->update(['contact_email' => 'zamzam@company.test', 'phone_number' => '0199ZAMZAM']);

        $this->get('http://alice.zz.example.test/contact')->assertOk()
            ->assertSee('01811111111')
            ->assertSee('hello@alice.test')
            ->assertDontSee('zamzam@company.test')
            ->assertDontSee('0199ZAMZAM');
    }

    public function test_other_company_pages_are_not_served_in_a_reseller_store(): void
    {
        $this->get('http://alice.zz.example.test/pages/terms')->assertNotFound();
    }

    public function test_the_company_still_serves_its_own_pages_on_its_own_domain(): void
    {
        $this->get('http://zz.example.test/pages/privacy-policy')->assertOk()->assertSee('ZamZam company privacy text');
    }

    public function test_the_tab_title_and_share_name_name_the_store_not_the_company(): void
    {
        $html = $this->get('http://alice.zz.example.test/products')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:site_name" content="Alice Shop">', $html);
        $this->assertStringContainsString('All products | Alice Shop', $html);
        $this->assertStringNotContainsString('ZamZam Intl', $html);
    }

    public function test_the_company_can_write_the_wording_with_placeholders(): void
    {
        $this->company->storefrontSetting->update(['reseller_page_privacy' => "Hello from :company at :address.\n\nWrite to :email.", 'reseller_page_about' => ':store is the best.']);

        $this->get('http://alice.zz.example.test/pages/privacy-policy')->assertOk()
            ->assertSee('Hello from Alice Trading Ltd at 12 Lake Road', false)
            ->assertSee('Write to hello@alice.test');
        $this->get('http://alice.zz.example.test/pages/about-us')->assertOk()->assertSee('Alice Shop is the best.');
    }

    public function test_the_fields_are_on_my_store_and_reseller_settings(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');

        Livewire::test(MyStore::class)
            ->assertFormSet(['reseller_company_name' => 'Alice Trading Ltd'])
            ->fillForm(['reseller_company_name' => 'Alice New Ltd', 'reseller_company_license' => 'TL-100'])
            ->call('save');

        $this->assertSame('Alice New Ltd', $this->reseller->fresh()->reseller_company_name);
        $this->assertSame('TL-100', $this->reseller->fresh()->reseller_company_license);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))->withSession(['current_company_id' => $this->company->getKey()]);
        app(CompanyContext::class)->set($this->company->fresh());

        Livewire::test(ResellerSettings::class)
            ->fillForm(['reseller_page_about' => 'About :store.', 'reseller_page_privacy' => 'Privacy of :company.'])
            ->call('save');

        $setting = $this->company->storefrontSetting()->first();
        $this->assertSame('About :store.', $setting->reseller_page_about);
        $this->assertSame('Privacy of :company.', $setting->reseller_page_privacy);
    }

    public function test_the_call_and_whatsapp_buttons_in_a_reseller_store_are_the_resellers_not_the_companys(): void
    {
        $this->company->storefrontSetting->update(['phone_number' => '0199ZAMZAM', 'whatsapp_number' => '01999000000', 'marketplace_helpline' => '0199HELPLINE']);
        $this->reseller->update(['reseller_whatsapp' => '01733333333']);

        foreach (['http://alice.zz.example.test/products', 'http://alice.zz.example.test/cart'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('0199ZAMZAM', $html);
            $this->assertStringNotContainsString('01999000000', $html);
            $this->assertStringNotContainsString('0199HELPLINE', $html);
        }

        $this->get('http://alice.zz.example.test/products')->assertSee('wa.me/01733333333', false);

        // The company's own store still shows its own.
        $this->get('http://zz.example.test/products')->assertOk()->assertSee('0199ZAMZAM', false);
    }

    public function test_the_thank_you_page_in_a_reseller_store_does_not_invite_to_the_companys_whatsapp_group(): void
    {
        $this->get('http://alice.zz.example.test/products')->assertOk();
        $this->post('http://alice.zz.example.test/cart/items/pages-item', ['quantity' => 1]);

        $location = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post('http://alice.zz.example.test/checkout', ['name' => 'Buyer', 'phone' => '01712340009', 'address' => 'Dhaka', 'payment_method' => 'cod'])
            ->assertRedirectContains('/checkout/success/')
            ->headers->get('Location');

        $this->get($location)->assertOk()->assertDontSee('Join WhatsApp group');

    }
}
