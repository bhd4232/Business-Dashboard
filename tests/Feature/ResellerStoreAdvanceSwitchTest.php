<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Filament\Reseller\Pages\MyStore;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\ResellerPixels;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-12-10: the mandatory online advance is ZamZam International's rule. In a reseller's store it is a
 * switch -- off for reseller stores by default, turned on by the company, and switchable off again by each reseller.
 */
class ResellerStoreAdvanceSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->company = Company::query()->create([
            'name' => 'Adv Co', 'slug' => 'adv-co', 'domain' => 'adv.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'ADVC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => true, 'online_payment_enabled' => true,
            'online_payment_gateway' => 'paystation',
            'new_customer_advance_message' => 'ZamZam International needs an advance.',
            'payment_credentials' => ['paystation_merchant_id' => 'm', 'paystation_password' => 'p'],
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Alice Owner', 'phone' => '01920000001', 'reseller_status' => 'approved',
            'reseller_slug' => 'alice-shop', 'reseller_subdomain' => 'alice', 'business_name' => 'Alice Shop', 'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Adv Item', 'sku' => 'ADV1', 'price' => 600, 'sale_price' => 600,
            'cost_price' => 300, 'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $this->product->getKey(), 'is_active' => true]);
    }

    protected function setting(): StorefrontSetting
    {
        return StorefrontSetting::query()->where('company_id', $this->company->getKey())->firstOrFail();
    }

    protected function fillCart(string $host): void
    {
        $this->get("http://{$host}/products")->assertOk();
        $this->post("http://{$host}/cart/items/".$this->product->slug, ['quantity' => 1]);
    }

    public function test_a_reseller_store_shows_no_advance_notice_and_places_the_order_without_payment_by_default(): void
    {
        $this->fillCart('alice.adv.example.test');

        $this->get('http://alice.adv.example.test/checkout')
            ->assertOk()
            ->assertDontSee('New customer delivery advance')
            ->assertDontSee('ZamZam International needs an advance.')
            ->assertDontSee('Weight-based rate:');

        $this->post('http://alice.adv.example.test/checkout', [
            'name' => 'New Buyer', 'phone' => '01712340001', 'address' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertRedirectContains('/checkout/success/');

        $this->assertSame(1, Order::withoutGlobalScopes()->count());
        $this->assertSame(0, StorefrontPayment::withoutGlobalScopes()->count());
    }

    public function test_the_resellers_pixels_get_the_sale_in_the_shape_the_platforms_ask_for(): void
    {
        $this->reseller->forceFill(['reseller_meta_pixel_id' => '123456789012345', 'reseller_ga_measurement_id' => 'G-ABC123XYZ', 'reseller_tiktok_pixel_id' => 'C4ABCDEF1234567890'])->save();
        $this->fillCart('alice.adv.example.test');

        $page = $this->followingRedirects()->post('http://alice.adv.example.test/checkout', [
            'name' => 'New Buyer', 'phone' => '01712340001', 'address' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertOk();
        $order = Order::withoutGlobalScopes()->with('items')->sole();
        $sale = ResellerPixels::purchase($order);

        // GA4: items are required and the value is the products alone; delivery has its own field.
        $this->assertSame(600.0, $sale['ga4']['value']);
        $this->assertSame(round((float) $order->shipping_fee, 2), $sale['ga4']['shipping']);
        $this->assertSame([['item_id' => (string) $this->product->getKey(), 'item_name' => 'Adv Item', 'price' => 600.0, 'quantity' => 1]], $sale['ga4']['items']);
        $this->assertSame([(string) $this->product->getKey()], $sale['tiktok']['content_ids']);
        $page->assertSee("gtag('event', 'purchase'", false)->assertSee("ttq.track('Purchase'", false)
            ->assertSee('reseller-'.$order->order_number, false)->assertDontSee('CompletePayment', false);
    }

    public function test_the_companys_own_store_still_asks_for_the_advance(): void
    {
        $this->fillCart('adv.example.test');

        $this->get('http://adv.example.test/checkout')
            ->assertOk()
            ->assertSee('New customer delivery advance');
    }

    public function test_when_the_company_turns_it_on_a_reseller_store_asks_for_the_advance(): void
    {
        $this->setting()->update(['reseller_store_advance_enabled' => true]);
        $this->fillCart('alice.adv.example.test');

        $this->get('http://alice.adv.example.test/checkout')
            ->assertOk()
            ->assertSee('New customer delivery advance')
            ->assertSee('ZamZam International needs an advance.');

        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 't']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 200, 'status' => 'success', 'payment_url' => 'https://pay.example/x']),
        ]);

        $this->post('http://alice.adv.example.test/checkout', [
            'name' => 'New Buyer', 'phone' => '01712340001', 'address' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertRedirect('https://pay.example/x');

        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->assertSame(1, StorefrontPayment::withoutGlobalScopes()->count());
    }

    public function test_a_reseller_can_switch_the_advance_off_for_their_own_store(): void
    {
        $this->setting()->update(['reseller_store_advance_enabled' => true]);
        $this->reseller->update(['reseller_advance_enabled' => false]);
        $this->fillCart('alice.adv.example.test');

        $this->get('http://alice.adv.example.test/checkout')->assertOk()->assertDontSee('New customer delivery advance');

        $this->post('http://alice.adv.example.test/checkout', [
            'name' => 'New Buyer', 'phone' => '01712340001', 'address' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertRedirectContains('/checkout/success/');

        $this->assertSame(1, Order::withoutGlobalScopes()->count());
        $this->assertSame(0, StorefrontPayment::withoutGlobalScopes()->count());
    }

    public function test_the_company_switch_is_on_reseller_settings_and_the_reseller_switch_in_my_store(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);

        Livewire::test(ResellerSettings::class)
            ->assertFormSet(['reseller_store_advance_enabled' => false])
            ->fillForm(['reseller_store_advance_enabled' => true])
            ->call('save');

        $this->assertTrue((bool) $this->setting()->fresh()->reseller_store_advance_enabled);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');

        Livewire::test(MyStore::class)
            ->assertFormFieldIsVisible('reseller_advance_enabled')
            ->fillForm(['reseller_advance_enabled' => false])
            ->call('save');

        $this->assertFalse((bool) $this->reseller->fresh()->reseller_advance_enabled);

        // With the company switch off again the field is not offered.
        $this->setting()->update(['reseller_store_advance_enabled' => false]);
        app(CompanyContext::class)->set($this->company->fresh());

        Livewire::test(MyStore::class)->assertFormFieldIsHidden('reseller_advance_enabled');
    }
}
