<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontPayment;
use App\Support\StorefrontApi\Signing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The online advance in the StorX panel (owner decision 2026-10-14, docs/api/reseller-api.md "Online advance"):
 * the store's gateway is offered next to the send-money numbers, the gateway sends the reseller back to the
 * panel's own page only, the gateway itself confirms the money, and another reseller's order is refused.
 * The gateway is faked: no real payment service is called.
 */
class StorxOnlineAdvanceApiTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    private const BACK = 'http://app.localhost/orders/paid';

    protected string $key;

    protected Product $fan;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildTeam();
        $this->settings(['online_payment_enabled' => true, 'online_payment_gateway' => 'zinipay', 'payment_credentials' => ['zinipay_api_key' => 'test_key']]);
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $this->fan = $this->product('Fan', wholesale: 500, price: 900);
        $sequence = Http::sequence();
        foreach (range(1, 6) as $number) {
            $sequence->push(['payment_url' => 'https://pay.zinipay.com/checkout/INV-'.$number]);
        }
        // The gateway confirms the amount the waiting payment asked for.
        Http::fake(['api.zinipay.com/v1/payment/create' => $sequence, 'api.zinipay.com/v1/payment/verify' => fn () => Http::response([
            'amount' => (float) StorefrontPayment::query()->where('invoice_id', 'INV-1')->value('amount'),
            'invoice_id' => 'INV-1', 'payment_method' => 'bkash', 'transaction_id' => 'ONLINE-1', 'status' => 'COMPLETED',
        ])]);
    }

    public function test_an_order_paid_online_goes_to_the_gateway_and_comes_back_to_the_panel_only(): void
    {
        $token = $this->token($this->leader);
        $this->send('GET', 'order-options', [], $token)->assertOk()->assertJsonPath('data.online', 'ZiniPay');

        // Another address to come back to is refused, and nothing is made.
        foreach (['https://evil.example/x', 'http://app.localhost/orders?x=1', 'https://app.localhost:8443/x', null] as $bad) {
            $this->send('POST', 'orders', $this->body(['return_url' => $bad]), $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('return_url');
        }
        $this->assertSame(0, Order::query()->count());

        $key = (string) Str::uuid();
        $answer = $this->send('POST', 'orders', $this->body(), $token, $key)->assertCreated()
            ->assertJsonPath('data.payment_url', 'https://pay.zinipay.com/checkout/INV-1')->json('data');
        // A second tap: the same order and the same page, no second payment.
        $this->send('POST', 'orders', $this->body(), $token, $key)->assertOk()->assertJsonPath('data.number', $answer['number']);
        $this->assertSame(1, Order::query()->count());

        $order = Order::query()->sole();
        $payment = $order->resellerAdvancePayments()->sole();
        $this->assertSame(StorefrontPayment::STATUS_PENDING, $payment->status);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/v1/payment/create')
            && $request['redirect_url'] === self::BACK.'?order='.$order->order_number.'&payment='.$payment->getKey().'&ref='.Signing::paymentRef($payment));

        $this->send('GET', 'orders/'.$order->order_number, [], $token)->assertJsonPath('data.payment', 'paying')
            ->assertJsonPath('data.pay_url', 'https://pay.zinipay.com/checkout/INV-1')->assertJsonPath('data.can_pay', true);

        // Back with a wrong ref, or as another reseller: not found, nothing asked of the gateway.
        $this->send('POST', 'orders/'.$order->order_number.'/payment/finish', ['payment' => $payment->getKey(), 'ref' => 'nope'], $token)->assertNotFound();
        $this->send('POST', 'orders/'.$order->order_number.'/payment/finish', ['payment' => $payment->getKey(), 'ref' => Signing::paymentRef($payment)], $this->token($this->member))->assertNotFound();
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/v1/payment/verify'));

        // Back as the reseller: the gateway is asked, the payment is entered once however often they come back.
        foreach ([1, 2] as $time) {
            $this->send('POST', 'orders/'.$order->order_number.'/payment/finish', ['payment' => $payment->getKey(), 'ref' => Signing::paymentRef($payment)], $token)
                ->assertOk()->assertJsonPath('data.paid', true);
        }
        $this->assertSame(StorefrontPayment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(1, OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->count());
        $this->send('GET', 'orders/'.$order->order_number, [], $token)->assertJsonPath('data.payment', 'verified')
            ->assertJsonPath('data.pay_url', null)->assertJsonPath('data.can_pay', false);
        $this->send('POST', 'orders/'.$order->order_number.'/payment', ['payment_method_id' => 'online', 'return_url' => self::BACK], $token, (string) Str::uuid())
            ->assertStatus(422)->assertJsonPath('error', 'nothing_to_pay');
    }

    public function test_a_rejected_payment_can_be_sent_again_online_and_only_by_its_reseller(): void
    {
        $order = $this->order($this->leader, $this->fan, method: 'zero');
        $order->resellerAdvancePayments()->update(['status' => StorefrontPayment::STATUS_FAILED]);
        $token = $this->token($this->leader);

        $this->send('GET', 'orders/'.$order->order_number, [], $token)->assertJsonPath('data.payment', 'rejected')->assertJsonPath('data.can_pay', true)
            ->assertJsonPath('data.to_send', 570);

        $body = ['payment_method_id' => 'online', 'return_url' => self::BACK];
        $this->send('POST', 'orders/'.$order->order_number.'/payment', $body, $this->token($this->member), (string) Str::uuid())->assertNotFound();

        $key = (string) Str::uuid();
        $this->send('POST', 'orders/'.$order->order_number.'/payment', $body, $token, $key)->assertCreated()
            ->assertJsonPath('data.payment_url', 'https://pay.zinipay.com/checkout/INV-1');
        $this->send('POST', 'orders/'.$order->order_number.'/payment', $body, $token, $key)->assertOk();
        $this->assertSame(1, $order->resellerAdvancePayments()->where('status', StorefrontPayment::STATUS_PENDING)->count());

        // A send-money number instead: no return address needed, and the online attempt is replaced.
        $this->send('POST', 'orders/'.$order->order_number.'/payment', ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'TRX-NEW'], $token, (string) Str::uuid())
            ->assertCreated()->assertJsonMissingPath('data.payment_url');
        $this->send('GET', 'orders/'.$order->order_number, [], $token)->assertJsonPath('data.payment', 'waiting');
    }

    public function test_online_is_refused_when_the_store_has_no_gateway(): void
    {
        $this->settings(['online_payment_enabled' => false]);
        $token = $this->token($this->leader);

        $this->send('GET', 'order-options', [], $token)->assertJsonPath('data.online', null);
        $this->send('POST', 'orders', $this->body(), $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('payment_method_id');
        $this->assertSame(0, Order::query()->count());
        Http::assertNothingSent();
    }

    /** @param  array<string, mixed>  $extra */
    protected function body(array $extra = []): array
    {
        return array_merge([
            'method' => 'zero', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur 10, Dhaka', 'separate_order' => true,
            'items' => [['product_id' => $this->fan->getKey(), 'quantity' => 1, 'price' => 900]],
            'payment_method_id' => 'online', 'return_url' => self::BACK,
        ], $extra);
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer)[1];
    }

    protected function send(string $method, string $path, array $body = [], ?string $token = null, ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key, 'X-Locale' => 'en',
        ]));
    }
}
