<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\MyStore;
use App\Filament\Reseller\Pages\Products;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\ResellerStoreSetup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-12-10: a reseller who clicks their store link before the minimum store setup is done gets a
 * warning that the store must be set up first, instead of the store opening or the link being shared.
 */
class ResellerStoreSetupWarningTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->company = Company::query()->create([
            'name' => 'Setup Co', 'slug' => 'setup-co', 'domain' => 'setup.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'SETC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true]);
        app(CompanyContext::class)->set($this->company);

        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Alice Owner', 'phone' => '01920000001', 'reseller_status' => 'approved',
            'reseller_slug' => 'alice-shop', 'business_name' => 'Alice Shop', 'is_active' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    protected function finishSetup(): void
    {
        $this->reseller->update([
            'reseller_store_name' => 'Alice Store',
            'reseller_about' => 'We sell good things.',
            'reseller_phone' => '01711111111',
            'reseller_company_address' => '12 Road, Dhaka',
        ]);
        app(CompanyContext::class)->set($this->company->fresh());
    }

    public function test_the_minimum_setup_is_the_name_the_about_text_a_contact_and_the_company_address(): void
    {
        $this->assertFalse(ResellerStoreSetup::ready($this->reseller));
        $this->assertSame(
            ['Store name', 'A few lines about your store', 'A phone or WhatsApp number', 'Company address'],
            ResellerStoreSetup::missing($this->reseller),
        );

        // Logo, banner, colour, welcome text, company e-mail and licence are optional; WhatsApp stands in for a phone.
        $this->reseller->update(['reseller_store_name' => 'Alice Store', 'reseller_about' => 'x', 'reseller_whatsapp' => '01711111111']);
        $this->assertSame(['Company address'], ResellerStoreSetup::missing($this->reseller->fresh()));

        $this->reseller->update(['reseller_company_address' => '12 Road']);
        $this->assertTrue(ResellerStoreSetup::ready($this->reseller->fresh()));
    }

    public function test_the_dashboard_buttons_warn_instead_of_opening_or_sharing_the_store(): void
    {
        $html = Livewire::test(Dashboard::class)->assertOk()->html();

        $this->assertStringContainsString('data-store-not-set-up', $html);
        $this->assertStringNotContainsString('wa.me/?text=', $html);
        $this->assertStringNotContainsString('facebook.com/sharer', $html);
        $this->assertStringNotContainsString('QR code of your store link', $html);

        Livewire::test(Dashboard::class)
            ->call('warnStoreNotSetUp')
            ->assertNotified(__('Set up your store first'));
    }

    public function test_the_dashboard_share_header_button_warns_too(): void
    {
        Livewire::test(Dashboard::class)
            ->callAction('shareStore')
            ->assertNotified(__('Set up your store first'));
    }

    public function test_the_warning_names_what_is_still_missing(): void
    {
        $this->reseller->update(['reseller_store_name' => 'Alice Store', 'reseller_phone' => '01711111111']);

        $component = Livewire::test(Dashboard::class)->call('warnStoreNotSetUp');

        $component->assertNotified(
            \Filament\Notifications\Notification::make()
                ->warning()
                ->persistent()
                ->title(__('Set up your store first'))
                ->body(__('Before you open or share your store link, please fill in: :parts.', ['parts' => 'A few lines about your store, Company address']))
                ->actions([\Filament\Actions\Action::make('setUpStore')->label(__('Set up now'))->button()->url(MyStore::getUrl())]),
        );
    }

    public function test_my_store_visit_and_share_buttons_and_copy_warn_before_the_setup_is_done(): void
    {
        $html = Livewire::test(MyStore::class)->assertOk()->html();
        $this->assertStringContainsString('data-store-not-set-up', $html);
        $this->assertStringNotContainsString('QR code of your store link', $html);

        Livewire::test(MyStore::class)->callAction('visitStore')->assertNotified(__('Set up your store first'));
        Livewire::test(MyStore::class)->callAction('shareStore')->assertNotified(__('Set up your store first'));
    }

    public function test_the_products_page_share_buttons_warn_before_the_setup_is_done(): void
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Setup Item', 'sku' => 'SET1', 'price' => 600, 'sale_price' => 600,
            'cost_price' => 300, 'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        $page = Livewire::test(Products::class)->call('toggleExpand', $product->getKey())->assertOk();
        $html = $page->html();
        $this->assertStringContainsString('data-store-not-set-up', $html);
        $this->assertStringNotContainsString('wa.me/?text=', $html);

        Livewire::test(Products::class)->call('warnStoreNotSetUp')->assertNotified(__('Set up your store first'));
    }

    public function test_once_the_minimum_is_done_the_links_open_and_share_as_before(): void
    {
        $this->finishSetup();

        $html = Livewire::test(Dashboard::class)->assertOk()->html();

        $this->assertStringNotContainsString('data-store-not-set-up', $html);
        $this->assertStringContainsString('wa.me/?text=', $html);
        $this->assertStringContainsString('facebook.com/sharer', $html);
        $this->assertStringContainsString('QR code of your store link', $html);

        Livewire::test(Dashboard::class)->call('warnStoreNotSetUp')->assertNotNotified();

        $myStore = Livewire::test(MyStore::class)->assertOk()->html();
        $this->assertStringNotContainsString('data-store-not-set-up', $myStore);
        $this->assertStringContainsString('QR code of your store link', $myStore);
    }

    public function test_the_stores_visitors_are_not_stopped_by_the_warning(): void
    {
        // The warning is for the reseller's own buttons; a store that was already shared keeps opening for customers.
        $this->get('http://setup.example.test/store/alice-shop')->assertOk();
    }
}
