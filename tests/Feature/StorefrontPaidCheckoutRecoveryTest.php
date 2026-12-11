<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner report 2026-12-10: a customer paid on a reseller's store, the money was taken, and no order, thank-you page
 * or message followed. A paid checkout that is left without an order is now found again, placed, and shown.
 */
class StorefrontPaidCheckoutRecoveryTest extends TestCase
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
            'name' => 'Recover Co', 'slug' => 'recover-co', 'domain' => 'rec.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'RECO', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => true, 'reseller_store_advance_enabled' => true, 'online_payment_enabled' => true,
            'online_payment_gateway' => 'paystation',
            'payment_credentials' => ['paystation_merchant_id' => 'm', 'paystation_password' => 'p'],
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Alice Owner', 'phone' => '01920000001', 'reseller_status' => 'approved',
            'reseller_slug' => 'alice-shop', 'reseller_subdomain' => 'alice', 'business_name' => 'Alice Shop', 'is_active' => true,
        ]);
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Recover Item', 'sku' => 'REC1', 'price' => 600, 'sale_price' => 600,
            'cost_price' => 300, 'stock' => 10, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        $this->get('http://alice.rec.example.test/products')->assertOk();
        $this->post('http://alice.rec.example.test/cart/items/'.$product->slug, ['quantity' => 1]);

        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['status_code' => '200', 'status' => 'success', 'token' => 't']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 200, 'status' => 'success', 'payment_url' => 'https://pay.example/x']),
        ]);
        // A new customer on the reseller store pays the delivery-charge advance online.
        $this->post('http://alice.rec.example.test/checkout', [
            'name' => 'Paying Customer', 'phone' => '01712340001', 'address' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertRedirect('https://pay.example/x');
    }

    protected function gatewayConfirms(StorefrontPayment $payment, string $amount): void
    {
        $answer = Http::response([
            'status_code' => 200, 'status' => 'success', 'trx_status' => 'Success',
            'payment_amount' => $amount, 'trx_id' => 'TRX-1', 'payment_method' => 'bkash',
        ]);

        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 't']),
            // With a transaction reference PayStation is asked one way, with the invoice number alone the other.
            'api.paystation.com.bd/retrive-transaction' => $answer,
            // Like the real endpoint: without the merchantId header it answers "Invalid Merchant ID".
            'api.paystation.com.bd/transaction-status' => fn ($request) => $request->hasHeader('merchantId')
                ? $answer
                : Http::response(['status_code' => '2001', 'status' => 'failed', 'message' => 'Invalid Merchant ID']),
        ]);
    }

    public function test_a_paid_checkout_the_customer_never_returned_from_is_placed_by_the_recovery_command(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        $this->assertNull($payment->order_id);
        $this->gatewayConfirms($payment, (string) $payment->amount);

        // Too fresh: the customer may still be paying.
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();
        $this->assertSame(0, Order::withoutGlobalScopes()->count());

        $this->travel(10)->minutes();
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();

        $order = Order::withoutGlobalScopes()->sole();
        $this->assertSame($payment->getKey(), StorefrontPayment::withoutGlobalScopes()->sole()->id);
        $this->assertSame($order->getKey(), $payment->fresh()->order_id);
        $this->assertSame($this->reseller->getKey(), $order->reseller_customer_id);
        $this->assertSame(StorefrontPayment::STATUS_COMPLETED, $payment->fresh()->status);

        // Run again: still one order.
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();
        $this->assertSame(1, Order::withoutGlobalScopes()->count());
    }

    public function test_a_payment_paystation_calls_successful_is_placed_as_an_order(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        // The wording and the nesting of the owner's real payment (2026-12-11: "SUCCESSFUL", "Transaction found").
        Http::fake([
            'api.paystation.com.bd/transaction-status' => fn ($request) => $request->hasHeader('merchantId')
                ? Http::response(['status_code' => '200', 'status' => 'success', 'message' => 'Transaction found', 'data' => [
                    'invoice_number' => $payment->invoice_id, 'trx_status' => 'SUCCESSFUL', 'trx_id' => 'TRX-9',
                    'payment_amount' => (string) $payment->amount, 'payment_method' => 'Nagad',
                ]])
                : Http::response(['status_code' => '2001', 'status' => 'failed', 'message' => 'Invalid Merchant ID']),
        ]);

        $this->travel(10)->minutes();
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();

        $order = Order::withoutGlobalScopes()->sole();
        $this->assertSame($order->getKey(), $payment->fresh()->order_id);
        $this->assertSame(StorefrontPayment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame('TRX-9', $payment->fresh()->transaction_id);
    }

    public function test_a_payment_the_customer_did_not_make_stays_without_an_order_and_says_why(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['token' => 't']),
            'api.paystation.com.bd/transaction-status' => Http::response(['status_code' => 200, 'status' => 'success', 'trx_status' => 'Pending', 'payment_amount' => '0']),
        ]);

        $this->travel(10)->minutes();
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();

        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->assertNotEmpty($payment->fresh()->payload['last_check']['message'] ?? null);
    }

    public function test_when_the_order_cannot_be_saved_the_reason_is_kept_on_the_payment(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        // The product the customer bought is gone, so the order cannot be built.
        Product::query()->delete();
        $this->gatewayConfirms($payment, (string) $payment->amount);

        $this->travel(10)->minutes();
        $this->artisan('storefront:recover-paid-checkouts')->assertSuccessful();

        $payment->refresh();
        $this->assertSame(StorefrontPayment::STATUS_COMPLETED, $payment->status);
        $this->assertNull($payment->order_id);
        $this->assertNotEmpty($payment->payload['placement_error']['message'] ?? null);
    }

    public function test_the_payments_list_shows_who_paid_and_places_the_order_on_demand(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        $this->gatewayConfirms($payment, (string) $payment->amount);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        app(CompanyContext::class)->set($this->company);

        Livewire::test(ListStorefrontPayments::class)
            ->assertSee('Paying Customer')
            ->assertSee('01712340001')
            ->assertSee('Alice Shop')
            ->callTableAction('placeOrder', $payment);

        $this->assertSame(1, Order::withoutGlobalScopes()->count());
        $this->assertNotNull($payment->fresh()->order_id);
    }

    public function test_a_gateway_that_cannot_be_reached_is_not_called_a_confirmed_payment_and_the_reason_is_kept(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        Http::fake([
            'api.paystation.com.bd/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Connection timed out after 10013 milliseconds'),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        app(CompanyContext::class)->set($this->company);

        Livewire::test(ListStorefrontPayments::class)
            ->callTableAction('placeOrder', $payment)
            ->assertNotified(__('The payment gateway could not be asked about this payment. Try again in a minute.'));

        $payment->refresh();
        $this->assertNull($payment->order_id);
        $this->assertStringContainsString('could not be asked', (string) ($payment->payload['last_check']['message'] ?? ''));
        $this->assertStringContainsString('cURL error 28', (string) ($payment->payload['last_check']['message'] ?? ''));

        // The recovery command says so too, and counts it apart from a failed order.
        $this->travel(10)->minutes();
        $this->artisan('storefront:recover-paid-checkouts')
            ->expectsOutputToContain('1 could not be checked (gateway not reached), 0 could not be placed')
            ->assertSuccessful();
    }

    public function test_paystations_own_notice_with_only_an_invoice_number_places_the_order(): void
    {
        $payment = StorefrontPayment::withoutGlobalScopes()->sole();
        $this->gatewayConfirms($payment, (string) $payment->amount);

        // No payment id in the address: PayStation knows only the invoice number we sent.
        $this->postJson('http://rec.example.test/webhooks/paystation', ['invoice_number' => 'no-such-invoice', 'trx_id' => 'X'])->assertOk();
        $this->assertSame(0, Order::withoutGlobalScopes()->count());

        $this->postJson('http://rec.example.test/webhooks/paystation', ['invoice_number' => $payment->invoice_id, 'trx_id' => 'TRX-1', 'trx_status' => 'Success'])->assertOk();

        $this->assertSame(1, Order::withoutGlobalScopes()->count());
        $this->assertNotNull($payment->fresh()->order_id);
    }
}
