<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerCoupon;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerExpense;
use App\Models\ResellerProduct;
use App\Models\ResellerStaff;
use App\Models\StockMovement;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Reports, expenses, stock, team, coupons (also at the store's checkout) and notifications of the StorX panel. */
class ResellerPanelToolsApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Hidden Co', 'slug' => 'hidden-co', 'domain' => 'hidden-co.example.test', 'domain_verified' => true, 'invoice_prefix' => 'HID',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'reseller_cost_per_unit' => 10, 'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $this->reseller = $this->makeCustomer('01711000001');
        $this->reseller->forceFill(['storx_label' => 'shop', 'reseller_store_name' => 'Rahim Store'])->save();
    }

    public function test_the_report_takes_expenses_off_the_profit(): void
    {
        $ring = $this->pick('Ring');
        $this->pick('Lamp');
        $total = $this->quote($ring)->json('data.total');
        $this->checkout($ring, $total)->assertCreated();
        Order::query()->sole()->forceFill(['status' => Order::STATUS_COMPLETED])->saveQuietly();

        $key = (string) Str::uuid();
        $body = ['title' => 'Facebook ad', 'amount' => 40.5, 'date' => now()->toDateString()];
        $this->panel('POST', 'expenses', $body)->assertStatus(422)->assertJsonPath('error', 'idempotency_key_required');
        $id = $this->panel('POST', 'expenses', $body, $key)->assertCreated()->json('data.id');
        $this->panel('POST', 'expenses', $body, $key)->assertOk();
        $this->panel('POST', 'expenses', ['amount' => 0] + $body, (string) Str::uuid())->assertJsonValidationErrors('amount');
        $this->panel('GET', 'expenses')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', 40.5);

        // 450 for the customer, 310 for the reseller.
        $month = $this->panel('GET', 'reports')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.key', 'this_month')
            ->assertJsonPath('data.0.orders', 1)->assertJsonPath('data.0.net_profit', 99.5)->assertJsonPath('data.0.return_rate', 0)->json('data.0');
        $this->assertEquals([$total, 140, 40.5, 1, 0], [$month['sales'], $month['profit'], $month['expenses'], $month['delivered'], $month['returned']]);
        $this->panel('GET', 'reports')->assertJsonPath('data.1.return_rate', null)->assertJsonPath('data.2.orders', 1);

        // What a return cost the reseller comes off too.
        (new ResellerDepositEntry)->forceFill(['company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(), 'order_id' => Order::query()->sole()->getKey(),
            'type' => ResellerDepositEntry::TYPE_RETURN_CHARGE, 'amount' => -30])->save();
        $this->panel('GET', 'reports')->assertJsonPath('data.0.return_cost', 30)->assertJsonPath('data.0.net_profit', 69.5);

        $stock = collect($this->panel('GET', 'stock')->assertOk()->assertJsonCount(2, 'data')->json('data'))->keyBy('name');
        $this->assertSame([1, null], [$stock['Ring']['sold'], $stock['Lamp']['days_left']]);
        $this->assertSame((int) floor($stock['Ring']['stock'] * 30), $stock['Ring']['days_left']);

        $this->panel('DELETE', 'expenses/'.$id, customer: $this->makeCustomer('01711000005'))->assertNotFound();
        $this->panel('DELETE', 'expenses/'.$id)->assertOk();
        $this->assertSame(0, ResellerExpense::query()->count());
    }

    public function test_a_staff_login_is_made_switched_off_and_given_a_new_password(): void
    {
        $body = ['name' => 'Karim', 'phone' => '+880 1722-000008', 'password' => 'first-password'];
        $this->panel('POST', 'team', $body, (string) Str::uuid())->assertJsonValidationErrors('phone');
        $body['phone'] = '+8801722000008';
        $this->panel('POST', 'team', ['password' => 'short'] + $body, (string) Str::uuid())->assertJsonValidationErrors('password');
        $key = (string) Str::uuid();
        $id = $this->panel('POST', 'team', $body, $key)->assertCreated()->json('data.id');
        $this->panel('POST', 'team', $body, $key)->assertOk()->assertJsonPath('data.id', $id);
        $this->panel('POST', 'team', $body, (string) Str::uuid())->assertJsonValidationErrors('phone');
        $list = $this->panel('GET', 'team')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.phone', '01722000008');
        $this->assertStringNotContainsString('password', $list->getContent());

        $token = $this->login('first-password')->assertOk()->json('data.token');
        $this->call_('GET', 'me', $token)->assertOk()->assertJsonPath('data.role', 'staff');

        $this->panel('POST', "team/{$id}/password", ['password' => 'second-password'])->assertOk();
        $this->call_('GET', 'me', $token)->assertUnauthorized();
        $this->login('first-password')->assertStatus(422);
        $token = $this->login('second-password')->assertOk()->json('data.token');

        $this->panel('PATCH', 'team/'.$id, ['is_active' => false])->assertOk();
        $this->call_('GET', 'orders', $token)->assertUnauthorized();
        $this->panel('PATCH', 'team/'.$id, ['is_active' => true])->assertOk();
        $this->call_('GET', 'orders', $token)->assertOk();

        $other = $this->makeCustomer('01711000005');
        $this->panel('GET', 'team', customer: $other)->assertJsonCount(0, 'data');
        $this->panel('PATCH', 'team/'.$id, ['is_active' => false], customer: $other)->assertNotFound();
        $this->panel('POST', "team/{$id}/password", ['password' => 'stolen-password'], customer: $other)->assertNotFound();

        // Somebody who became a reseller owns their login now.
        Customer::query()->where('phone', '01722000008')->sole()->forceFill(['reseller_status' => 'approved'])->save();
        $this->panel('POST', "team/{$id}/password", ['password' => 'third-password'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->login('second-password')->assertOk();
    }

    public function test_a_coupon_comes_off_the_resellers_profit_and_never_more(): void
    {
        $ring = $this->pick('Ring');
        $plain = $this->quote($ring)->assertOk()->assertJsonPath('data.coupon', null)->assertJsonPath('data.coupon_problem', null)->json('data.total');

        $key = (string) Str::uuid();
        $body = ['code' => ' eid10 ', 'type' => 'percent', 'value' => 10, 'usage_limit' => 1, 'expires_on' => now()->toDateString()];
        $id = $this->panel('POST', 'coupons', $body, $key)->assertCreated()->json('data.id');
        $this->panel('POST', 'coupons', $body, $key)->assertOk()->assertJsonPath('data.id', $id);
        $this->panel('POST', 'coupons', $body, (string) Str::uuid())->assertJsonValidationErrors('code');
        $this->panel('POST', 'coupons', ['code' => 'X', 'starts_on' => '2026-12-20', 'expires_on' => '2026-12-19'] + $body, (string) Str::uuid())->assertJsonValidationErrors('expires_on');
        $this->panel('POST', 'coupons', ['code' => 'X', 'value' => 101] + $body, (string) Str::uuid())->assertJsonValidationErrors(['value' => __('A discount can be at most 100%.')]);
        $this->panel('POST', 'coupons', ['code' => 'BIG', 'type' => 'fixed', 'value' => 5000], (string) Str::uuid())->assertCreated();
        // Good until the end of its last day.
        $this->panel('GET', 'coupons')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.code', 'EID10')->assertJsonPath('data.1.state', 'on');

        $this->quote($ring, 'NOPE')->assertOk()->assertJsonPath('data.coupon', null)->assertJsonPath('data.total', $plain)
            ->assertJsonPath('data.coupon_problem', __('This coupon code is not valid in this store.'));
        // The profit is 140, so 5000 off is 140 off.
        $this->assertEquals($plain - 140, $this->quote($ring, 'big')->json('data.total'));
        $quote = $this->quote($ring, 'eid10')->assertJsonPath('data.coupon.code', 'EID10')->json('data');
        $this->assertEquals([45, $plain - 45], [$quote['coupon']['discount'], $quote['total']]);

        // The total with the coupon is what the customer agrees to.
        $this->checkout($ring, $plain, 'EID10')->assertStatus(409)->assertJsonPath('error', 'price_changed')->assertJsonPath('quote.coupon.code', 'EID10');
        $this->checkout($ring, $quote['total'], 'NOPE')->assertStatus(422)->assertJsonValidationErrors('coupon_code');
        $this->assertSame(0, Order::query()->count());
        $placed = $this->checkout($ring, $quote['total'], 'EID10')->assertCreated()->json('data');

        $order = Order::query()->sole();
        $this->assertEquals([45, $quote['total'], 95], [(float) $order->discount, (float) $order->total_amount, (float) $order->resellerCommission->amount]);
        $this->assertEquals(45, $this->store('GET', 'orders/'.$placed['number'].'?token='.$placed['token'])->assertOk()->json('data.discount'));

        $this->panel('GET', 'coupons')->assertJsonPath('data.1.used', 1)->assertJsonPath('data.1.state', 'used_up');
        $this->quote($ring, 'EID10')->assertJsonPath('data.coupon', null);
        $this->checkout($ring, $quote['total'], 'EID10')->assertStatus(422)->assertJsonValidationErrors('coupon_code');

        $other = $this->makeCustomer('01711000005');
        $this->panel('PATCH', 'coupons/'.$id, ['is_active' => false], customer: $other)->assertNotFound();
        $this->panel('DELETE', 'coupons/'.$id, customer: $other)->assertNotFound();
        $big = ResellerCoupon::query()->where('code', 'BIG')->sole();
        $this->panel('PATCH', 'coupons/'.$big->getKey(), ['is_active' => false])->assertOk();
        $this->quote($ring, 'BIG')->assertJsonPath('data.coupon', null);
        $this->panel('DELETE', 'coupons/'.$big->getKey())->assertOk();
        $this->assertSame(1, ResellerCoupon::query()->count());
    }

    public function test_another_stores_coupon_does_not_work(): void
    {
        $ring = $this->pick('Ring');
        $this->panel('POST', 'coupons', ['code' => 'THEIRS', 'type' => 'fixed', 'value' => 20], (string) Str::uuid(), $this->makeCustomer('01711000005'))->assertCreated();

        $this->quote($ring, 'THEIRS')->assertJsonPath('data.coupon', null);
    }

    public function test_the_bell_shows_the_owners_messages_until_they_are_read(): void
    {
        app(ResellerNotificationService::class)->sendInApp($this->company->getKey(), ResellerNotificationService::EVENT_APPROVED, $this->reseller->getKey(), null, null);
        $staff = $this->makeStaff();

        $this->panel('GET', 'me')->assertJsonPath('data.unread', 1);
        $alert = $this->panel('GET', 'alerts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.event', 'approved')->assertJsonPath('data.0.read', false)->json('data.0');
        $this->assertNotSame('', $alert['title']);
        $this->assertStringContainsString('Shop', $alert['text']);
        $this->panel('GET', 'alerts', customer: $staff)->assertOk()->assertJsonCount(0, 'data');

        $this->panel('POST', 'alerts/read', customer: $staff)->assertOk();
        $this->panel('GET', 'me')->assertJsonPath('data.unread', 1);
        $this->panel('POST', 'alerts/read')->assertOk();
        $this->panel('GET', 'alerts')->assertJsonPath('unread', 0)->assertJsonPath('data.0.read', true);
    }

    public function test_staff_reach_none_of_the_owners_pages(): void
    {
        $staff = $this->makeStaff();

        foreach (['GET reports', 'GET stock', 'GET expenses', 'POST expenses', 'DELETE expenses/1', 'GET team', 'POST team', 'PATCH team/1', 'POST team/1/password', 'GET coupons', 'POST coupons', 'PATCH coupons/1', 'DELETE coupons/1'] as $call) {
            [$method, $path] = explode(' ', $call);
            $this->panel($method, $path, customer: $staff)->assertForbidden()->assertJsonPath('error', 'owner_only');
        }
    }

    protected function quote(Product $product, ?string $code = null): TestResponse
    {
        return $this->store('POST', 'quote', ['items' => [['slug' => $product->slug, 'quantity' => 1]], 'address' => 'House 1, Mirpur, Dhaka', 'coupon_code' => $code]);
    }

    protected function checkout(Product $product, float $total, ?string $code = null): TestResponse
    {
        // No SMS or courier look-up from a test.
        Queue::fake();

        return $this->store('POST', 'checkout', [
            'items' => [['slug' => $product->slug, 'quantity' => 1]], 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur, Dhaka', 'payment_method' => 'cod',
            'expected_total' => $total, 'return_url' => 'https://shop.storx.cc/order/payment', 'cancel_url' => 'https://shop.storx.cc/checkout', 'client_ip' => '203.0.113.5', 'coupon_code' => $code,
        ], (string) Str::uuid());
    }

    protected function store(string $method, string $path, array $body = [], ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/stores/shop/'.$path, $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => $key]));
    }

    protected function panel(string $method, string $path, array $body = [], ?string $key = null, ?Customer $customer = null): TestResponse
    {
        return $this->call_($method, $path, StorefrontCustomerToken::issue($customer ?? $this->reseller, false, null)[1], $body, $key);
    }

    protected function call_(string $method, string $path, ?string $token, array $body = [], ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key]));
    }

    protected function login(string $password): TestResponse
    {
        return $this->call_('POST', 'login', null, ['identifier' => '01722000008', 'password' => $password]);
    }

    protected function makeStaff(): Customer
    {
        $staff = $this->makeCustomer('01711000009', null);
        (new ResellerStaff)->forceFill(['company_id' => $this->company->getKey(), 'reseller_customer_id' => $this->reseller->getKey(), 'customer_id' => $staff->getKey(), 'is_active' => true])->save();

        return $staff->fresh();
    }

    protected function makeCustomer(string $phone, ?string $status = 'approved'): Customer
    {
        $customer = new Customer(['name' => 'Person', 'phone' => $phone, 'is_active' => true] + ($status ? ['reseller_status' => $status, 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop'] : []));
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer->fresh();
    }

    /** Sells at 450; the reseller pays 310 (tier 300 + 10). */
    protected function pick(string $name): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'T-'.Str::random(6), 'price' => 450, 'sale_price' => 450, 'cost_price' => 200,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => 300]], 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 20]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        return $product->fresh();
    }
}
