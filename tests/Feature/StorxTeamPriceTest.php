<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerTeamCommission;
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

/** The team program (a member buys at the company's price + 10%, the leader earns the 10%) on the StorX panel and in a StorX store. */
class StorxTeamPriceTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->buildTeam();
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $this->member->forceFill(['storx_label' => 'mitu', 'reseller_store_name' => 'Mitu Store'])->save();
    }

    public function test_the_panel_shows_and_uses_the_price_the_member_pays(): void
    {
        $ring = $this->product('Ring', 200);
        $body = ['method' => 'store', 'name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10',
            'items' => [['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 300]]];

        foreach ([[$this->leader, 200, 200], [$this->member, 220, 160]] as [$reseller, $cost, $profit]) {
            $this->panel($reseller, 'GET', 'products')->assertOk()->assertJsonPath('data.0.cost', $cost);
            $this->panel($reseller, 'GET', 'order-options')->assertOk()->assertJsonPath('data.products.0.cost', $cost);
            $this->panel($reseller, 'POST', 'orders/quote', $body)->assertOk()->assertJsonPath('data.profit', $profit);
        }

        $low = ['items' => [['price' => 210] + $body['items'][0]]] + $body;
        $this->panel($this->member, 'POST', 'orders/quote', $low)->assertStatus(422)->assertJsonValidationErrors('items.0.price');

        $this->panel($this->member, 'POST', 'orders', $body)->assertCreated();
        $this->assertLeaderEarns(40);
    }

    public function test_an_order_in_a_members_store_gives_the_leader_their_share(): void
    {
        $ring = $this->product('Ring', 200);

        $this->checkout($ring->slug, 1070)->assertCreated();

        $line = Order::query()->sole()->items()->sole();
        $this->assertSame([1000.0, 220.0, 20.0], [(float) $line->unit_price, (float) $line->reseller_base_price, (float) $line->reseller_team_share]);
        $this->assertLeaderEarns(20);
    }

    public function test_an_order_paid_online_gives_the_same_share(): void
    {
        $ring = $this->product('Ring', 200);
        $this->company->storefrontSetting->forceFill([
            'online_payment_enabled' => true, 'online_payment_gateway' => 'paystation', 'payment_credentials' => ['paystation_merchant_id' => 'test-mid', 'paystation_password' => 'test-pass'],
            'new_customer_delivery_advance_enabled' => true, 'reseller_store_advance_enabled' => true,
        ])->save();
        Http::fake([
            'api.paystation.com.bd/grant-token' => Http::response(['status_code' => '200', 'status' => 'success', 'token' => 'tok-abc']),
            'api.paystation.com.bd/create-payment' => Http::response(['status_code' => 200, 'status' => 'success', 'payment_url' => 'https://pay.paystation.com.bd/checkout/x']),
            'api.paystation.com.bd/*transaction*' => Http::response(['status_code' => 200, 'status' => 'success', 'trx_status' => 'Success', 'payment_amount' => '70', 'trx_id' => 'PS-1', 'payment_method' => 'bkash']),
        ]);

        $this->checkout($ring->slug, 1070)->assertOk()->assertJsonPath('data.status', 'payment_required');
        $payment = StorefrontPayment::query()->sole();
        $this->store('payments/'.$payment->getKey().'/finalize', ['ref' => Signing::paymentRef($payment)])->assertOk();

        $this->assertLeaderEarns(20);
    }

    protected function assertLeaderEarns(float $amount): void
    {
        $row = ResellerTeamCommission::query()->sole();
        $this->assertSame([$this->leader->getKey(), $this->member->getKey(), $amount], [(int) $row->leader_id, (int) $row->member_id, (float) $row->amount]);
    }

    protected function panel(Customer $reseller, string $method, string $path, array $body = []): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, [
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => StorefrontCustomerToken::issue($reseller, false, null)[1], 'Idempotency-Key' => (string) Str::uuid(),
        ]);
    }

    protected function checkout(string $slug, float $total): TestResponse
    {
        return $this->store('checkout', ['items' => [['slug' => $slug, 'quantity' => 1]], 'name' => 'Buyer', 'phone' => '01877886233', 'address' => 'House 1, Mirpur, Dhaka',
            'payment_method' => 'cod', 'expected_total' => $total, 'return_url' => 'https://mitu.storx.cc/order/payment', 'cancel_url' => 'https://mitu.storx.cc/checkout', 'client_ip' => '203.0.113.5']);
    }

    protected function store(string $path, array $body): TestResponse
    {
        return $this->json('POST', '/api/v1/stores/mitu/'.$path, $body, ['Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => (string) Str::uuid()]);
    }
}
