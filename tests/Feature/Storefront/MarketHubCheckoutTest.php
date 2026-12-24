<?php

namespace Tests\Feature\Storefront;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\MoneyFormatter;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Market Hub cart, checkout, order success and tracking pages (docs/storefront-redesign PLAN.md P3). */
class MarketHubCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        StorefrontThemeRegistry::flushViewCache();
    }

    public function test_the_cart_shows_the_items_the_sale_price_and_the_checkout_link(): void
    {
        $this->store('mh-cart.example.test');
        $speaker = $this->product('Hub Speaker', 1000, 850);
        $cable = $this->product('Hub Cable', 200, null);

        $this->post('http://mh-cart.example.test/cart/items/'.$speaker->slug, ['quantity' => 2]);
        $this->post('http://mh-cart.example.test/cart/items/'.$cable->slug, ['quantity' => 1]);

        $this->get('http://mh-cart.example.test/cart')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.cart.show')
            ->assertSee('data-mh-layout="market-hub"', false)
            ->assertSee('data-mh-page="cart"', false)
            ->assertSee('Hub Speaker')
            ->assertSee('Hub Cable')
            // 2 x 850 = 1,700 for the speaker; the subtotal is 1,900. The regular 1,000 is struck through.
            ->assertSee(MoneyFormatter::currency(1700))
            ->assertSee(MoneyFormatter::currency(1900))
            ->assertSee('mh-price-now !text-base is-sale', false)
            ->assertSee(MoneyFormatter::currency(1000))
            ->assertSee('data-cart-line-form', false)
            ->assertSee('data-qty-stepper', false)
            ->assertSee('name="quantity"', false)
            ->assertSee('href="http://mh-cart.example.test/checkout"', false)
            ->assertSee('data-mh-checkout-link', false)
            ->assertSee('data-mobile-checkout-bar', false)
            ->assertSee('Continue to checkout');
    }

    public function test_cart_update_and_remove_still_work_and_an_empty_cart_offers_the_catalog(): void
    {
        $this->store('mh-cart-edit.example.test');
        $product = $this->product('Hub Lamp', 300, null);

        $this->post('http://mh-cart-edit.example.test/cart/items/'.$product->slug, ['quantity' => 1]);
        $this->patch('http://mh-cart-edit.example.test/cart/items/'.$product->slug, ['quantity' => 3])->assertRedirect();
        $this->get('http://mh-cart-edit.example.test/cart')->assertSee(MoneyFormatter::currency(900));

        $this->delete('http://mh-cart-edit.example.test/cart/items/'.$product->slug)->assertRedirect();
        $this->get('http://mh-cart-edit.example.test/cart')
            ->assertOk()
            ->assertSee('data-mh-cart-empty', false)
            ->assertSee('Your cart is empty')
            ->assertSee('Browse products')
            ->assertDontSee('data-mh-checkout-link', false);
    }

    public function test_the_checkout_keeps_the_form_action_and_every_field_of_the_default_checkout(): void
    {
        $company = $this->store('mh-checkout.example.test', ['delivery_time_inside' => '1-2 working days']);
        StorefrontPaymentMethod::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL, 'name' => 'bKash (Send Money)',
            'account_number' => '01700000000', 'instructions' => 'Send the full amount first.', 'is_active' => true, 'sort_order' => 1,
        ]);
        $speaker = $this->product('Hub Speaker', 1000, 850);

        $this->post('http://mh-checkout.example.test/cart/items/'.$speaker->slug, ['quantity' => 2]);

        $response = $this->get('http://mh-checkout.example.test/checkout')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.checkout.show')
            ->assertSee('data-mh-page="checkout"', false)
            ->assertSee('action="http://mh-checkout.example.test/checkout"', false)
            ->assertSee('x-data="{', false)
            ->assertSee('insideDhakaKeywords', false)
            ->assertSee('Cash on Delivery')
            ->assertSee('bKash (Send Money)')
            ->assertSee('Send Money to')
            ->assertSee('Hub Speaker')
            ->assertSee(MoneyFormatter::currency(1700))
            ->assertSee('data-checkout-delivery-time', false)
            ->assertSee('1-2 working days')
            ->assertSee('data-mh-order-summary', false)
            ->assertSee('data-mobile-checkout-bar', false)
            ->assertSee('window.mhCoMoney', false)
            // The shared checkout script (autosave, leave guard, double-submit lock).
            ->assertSee("document.getElementById('checkout-form')", false);
        $html = $response->getContent();

        // Every field name and id of the default checkout view is present in the Market Hub checkout.
        $default = file_get_contents(resource_path('views/storefront/checkout/show.blade.php'));
        preg_match_all('/\bname="([a-z_]+)"/', $default, $names);
        // The coupon box is only drawn where a coupon can be used (a reseller's
        // store), so it is checked in the view's source, not on this page.
        $names = array_values(array_diff(array_unique($names[1]), ['coupon_code']));
        $this->assertStringContainsString('name="coupon_code"', file_get_contents(resource_path('views/storefront/themes/market-hub/checkout/show.blade.php')));
        $this->assertStringContainsString('id="checkout-coupon-code"', file_get_contents(resource_path('views/storefront/themes/market-hub/checkout/show.blade.php')));
        $this->assertEqualsCanonicalizing(['name', 'phone', 'email', 'address', 'payment_method', 'sender_number', 'trx_id', 'note'], $names);
        foreach ($names as $name) {
            $this->assertStringContainsString('name="'.$name.'"', $html, "Missing field {$name}.");
        }

        preg_match_all('/\bid="([a-z-]+)"/', $default, $ids);
        foreach (array_unique($ids[1]) as $id) {
            if (in_array($id, ['checkout-errors', 'checkout-payment-unavailable', 'checkout-payment-errors', 'checkout-preorder-payment-unavailable', 'online-gateway-payment-instructions', 'checkout-coupon-code'], true)
                || str_ends_with($id, '-error')) {
                continue; // Only drawn on an error, a blocked checkout (covered below), with an online gateway or where a coupon can be used.
            }
            $this->assertStringContainsString('id="'.$id.'"', $html, "Missing id {$id}.");
        }

        // Both order buttons (summary and phone bar) submit the checkout form.
        $this->assertSame(2, preg_match_all('/<button(?=[^>]*data-checkout-submit)(?=[^>]*form="checkout-form")[^>]*>/', $html));
    }

    public function test_the_checkout_shows_the_advance_notices_vat_and_the_validation_errors(): void
    {
        $this->store('mh-checkout-rules.example.test', [
            'new_customer_delivery_advance_enabled' => true,
            'vat_enabled' => true, 'vat_rate' => 5, 'vat_mode' => StorefrontSetting::VAT_MODE_EXCLUSIVE,
        ]);
        $product = $this->product('Hub Lamp', 200, null);
        $this->post('http://mh-checkout-rules.example.test/cart/items/'.$product->slug, ['quantity' => 2]);

        $this->get('http://mh-checkout-rules.example.test/checkout')
            ->assertOk()
            ->assertSee('data-mh-advance-note', false)
            ->assertSee('New customer delivery advance')
            ->assertSee('Weight-based rate:')
            ->assertSee('data-checkout-vat', false)
            ->assertSee(MoneyFormatter::currency(20));

        $this->post('http://mh-checkout-rules.example.test/checkout', ['name' => '', 'phone' => '', 'address' => '', 'payment_method' => 'cod'])
            ->assertSessionHasErrors(['name', 'phone', 'address']);

        $this->get('http://mh-checkout-rules.example.test/checkout')
            ->assertOk()
            ->assertSee('Please review the highlighted checkout details.')
            ->assertSee('data-checkout-errors', false)
            ->assertSee('id="checkout-name-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee("address: ''", false);
    }

    public function test_the_checkout_is_blocked_without_a_payment_path(): void
    {
        $company = $this->store('mh-checkout-nopay.example.test');
        StorefrontPaymentMethod::withoutGlobalScopes()->where('company_id', $company->getKey())->update(['is_active' => false]);
        $product = $this->product('Hub Lamp', 200, null);
        $this->post('http://mh-checkout-nopay.example.test/cart/items/'.$product->slug, ['quantity' => 1]);

        $html = $this->get('http://mh-checkout-nopay.example.test/checkout')
            ->assertOk()
            ->assertSee('id="checkout-payment-unavailable"', false)
            ->getContent();

        $this->assertSame(2, preg_match_all('/<button(?=[^>]*data-checkout-submit)(?=[^>]*disabled)(?=[^>]*aria-describedby="checkout-payment-unavailable")[^>]*>/', $html));
    }

    public function test_placing_an_order_still_works_and_the_success_and_track_pages_render(): void
    {
        $this->store('mh-place.example.test', ['delivery_first_kg_inside' => 60, 'delivery_time_inside' => '1-2 working days']);
        $product = $this->product('Hub Speaker', 1000, 850);

        $this->post('http://mh-place.example.test/cart/items/'.$product->slug, ['quantity' => 2]);
        $successUrl = $this->post('http://mh-place.example.test/checkout', [
            'name' => 'Rahim Uddin', 'phone' => '01712345678', 'address' => 'House 5, Road 3, Dhanmondi, Dhaka', 'payment_method' => 'cod',
        ])->assertRedirectContains('/checkout/success/')->headers->get('Location');

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(1760.0, (float) $order->total_amount);

        $this->get($successUrl)
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.checkout.success')
            ->assertSee('data-mh-success', false)
            ->assertSee('Thank you, Rahim Uddin.')
            ->assertSee($order->order_number)
            ->assertSee('Awaiting confirmation')
            ->assertSee(MoneyFormatter::currency(850).' &times; 2', false)
            ->assertSeeInOrder(['Subtotal', MoneyFormatter::currency(1700), 'Delivery charge', MoneyFormatter::currency(60), 'Total', MoneyFormatter::currency(1760), 'Amount due on delivery', MoneyFormatter::currency(1760)])
            ->assertSee('1-2 working days')
            ->assertSee('data-mh-whatsapp-group', false)
            ->assertSee('Submit a complaint')
            ->assertSee('Track this order');

        $this->get('http://mh-place.example.test/track')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.track.show')
            ->assertSee('data-mh-page="track"', false)
            ->assertSee('name="order_number"', false)
            ->assertSee('name="phone"', false)
            ->assertSee('Enter an order number')
            ->assertDontSee('data-track-result', false);

        $this->get('http://mh-place.example.test/track/'.$order->order_number.'?phone=01712345678')
            ->assertOk()
            ->assertSee('data-track-result', false)
            ->assertSee($order->order_number)
            ->assertSee('Hub Speaker')
            ->assertSeeInOrder(['data-track-step="placed" data-state="current"', 'data-track-step="confirmed" data-state="todo"', 'data-track-step="on_the_way" data-state="todo"', 'data-track-step="delivered" data-state="todo"'], false)
            ->assertSee('data-track-due', false);

        $this->get('http://mh-place.example.test/track/'.$order->order_number.'?phone=01799999999')
            ->assertOk()
            ->assertSee('data-track-not-found', false)
            ->assertDontSee('Hub Speaker');
    }

    public function test_a_reseller_store_cart_checkout_and_success_stay_inside_the_store(): void
    {
        $company = $this->store('mh-reseller.example.test', ['phone_number' => '01700000001']);
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Hub Reseller', 'phone' => '01910001111',
            'reseller_status' => 'approved', 'reseller_slug' => 'hub-shop', 'business_name' => 'Hub Shop', 'is_active' => true,
        ]);
        $reseller->forceFill(['reseller_store_name' => 'Rina Hub Store', 'reseller_phone' => '01822222222'])->save();
        $product = $this->product('Reseller Hub Lamp', 500, null);
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        $base = 'http://mh-reseller.example.test/store/hub-shop';
        $this->post($base.'/cart/items/'.$product->slug, ['quantity' => 1])->assertRedirect();

        $this->get($base.'/cart')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.cart.show')
            ->assertSee('data-mh-store="reseller"', false)
            ->assertSee('Reseller Hub Lamp')
            ->assertSee('Rina Hub Store')
            ->assertSee('href="'.$base.'/checkout"', false)
            ->assertSee('action="'.$base.'/cart/items/'.$product->slug.'"', false);

        $html = $this->get($base.'/checkout')
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.checkout.show')
            ->assertSee('data-mh-store="reseller"', false)
            ->assertSee('action="'.$base.'/checkout"', false)
            ->assertSee('Your order is sent to Rina Hub Store for review and confirmation.')
            ->assertSee('href="'.$base.'/cart"', false)
            ->getContent();
        foreach (['name', 'phone', 'email', 'address', 'payment_method', 'note'] as $name) {
            $this->assertStringContainsString('name="'.$name.'"', $html);
        }

        $successUrl = $this->post($base.'/checkout', [
            'name' => 'Store Buyer', 'phone' => '01700333444', 'address' => 'Uttara, Dhaka', 'payment_method' => 'cod',
        ])->assertRedirectContains($base.'/checkout/success/')->headers->get('Location');

        $order = Order::query()->where('source', Order::SOURCE_STOREFRONT)->latest('id')->firstOrFail();
        $this->assertSame($reseller->getKey(), $order->reseller_customer_id);

        // The signed success URL stays under /store/{slug}, so the thank-you page is drawn in the reseller's store.
        $this->get($successUrl)
            ->assertOk()
            ->assertViewIs('storefront.themes.market-hub.checkout.success')
            ->assertSee('data-mh-success', false)
            ->assertSee('data-mh-store="reseller"', false)
            ->assertSee('Rina Hub Store')
            ->assertSee('Thank you, Store Buyer.')
            ->assertSee($order->order_number);

        // Without a valid signature the store's thank-you page is not shown to strangers.
        $this->get($base.'/checkout/success/'.$order->getRouteKey())->assertNotFound();
    }

    public function test_the_pages_are_translated_to_bangla(): void
    {
        $this->store('mh-bangla.example.test');
        $product = $this->product('Hub Lamp', 200, null);
        $this->post('http://mh-bangla.example.test/cart/items/'.$product->slug, ['quantity' => 1]);

        app()->setLocale('bn');

        $this->get('http://mh-bangla.example.test/cart')->assertOk()->assertSee('শপিং কার্ট');
        $this->get('http://mh-bangla.example.test/checkout')->assertOk()->assertSee('যোগাযোগের তথ্য')->assertSee('অর্ডার করুন / পেমেন্টে যান');
        $this->get('http://mh-bangla.example.test/track')->assertOk()->assertSee('আপনার অর্ডার ট্র্যাক করুন');
    }

    protected function store(string $domain, array $settings = []): Company
    {
        $company = Company::query()->create([
            'name' => 'Hub '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'storefront_theme' => StorefrontThemeRegistry::MARKET_HUB, 'homepage_template' => StorefrontThemeRegistry::MARKET_HUB_HOME,
            'new_customer_delivery_advance_enabled' => false,
            ...$settings,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    protected function product(string $name, float $price, ?float $salePrice): Product
    {
        return Product::query()->create([
            'name' => $name, 'sku' => Str::upper(Str::slug($name)), 'price' => $price, 'sale_price' => $salePrice, 'cost_price' => $price * 0.5,
            'stock' => 20, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
    }
}
