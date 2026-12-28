<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\ResellerStaff;
use App\Models\StockMovement;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerOrderPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The StorX panel's order editing, invoice and courier check (docs/api/reseller-api.md). */
class ResellerOrderEditApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected StorefrontPaymentMethod $bkash;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Order Co', 'slug' => 'order-co', 'domain' => 'order-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'ORC', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 10,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $this->reseller = $this->makeCustomer('01711000001');
        $this->bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'is_active' => true,
        ]);
        Queue::fake();
    }

    public function test_the_quote_is_what_the_changed_order_is_saved_with(): void
    {
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $lamp = $this->pick('Lamp', tier: 100, price: 200);
        $order = $this->place($ring);
        $path = 'orders/'.$order->order_number;

        $this->call_('GET', $path)->assertOk()->assertJsonPath('data.can_edit', true);
        $form = $this->call_('GET', $path.'/edit')->assertOk()
            ->assertJsonPath('data.method', 'store')->assertJsonPath('data.address', 'Dhaka, Mirpur')
            ->assertJsonPath('data.items.0.price', 500)->assertJsonPath('data.items.0.least_store', 310)->json('data');

        $body = ['method' => 'store', 'name' => 'New Name', 'phone' => '01722000009', 'address' => "Road 5,\nChattogram", 'items' => [
            ['item_id' => $form['items'][0]['item_id'], 'quantity' => 3, 'price' => 520],
            ['product_id' => $lamp->getKey(), 'quantity' => 1, 'price' => 250],
        ]];
        $quote = $this->call_('POST', $path.'/quote', $body)->assertOk()->assertJsonPath('data.profit', 770)->json('data');
        $this->assertSame(1, $order->fresh()->items()->count());

        $key = (string) Str::uuid();
        $this->call_('PATCH', $path, $body)->assertStatus(422)->assertJsonPath('error', 'idempotency_key_required');
        $this->call_('PATCH', $path, $body, $key)->assertCreated()->assertJsonPath('data.number', $order->order_number);
        $this->call_('PATCH', $path, $body, $key)->assertOk();

        $this->call_('GET', $path)->assertOk()
            ->assertJsonPath('data.bill.total', $quote['total'])->assertJsonPath('data.profit', 770)
            ->assertJsonPath('data.customer', 'New Name')->assertJsonPath('data.address', 'Road 5, Chattogram')
            ->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.0.quantity', 3);
    }

    public function test_a_known_customer_gets_the_new_address_but_a_reseller_keeps_their_own(): void
    {
        $ring = $this->pick('Ring', tier: 300, price: 450);
        $colleague = $this->makeCustomer('01711000007');
        $colleague->forceFill(['address' => 'Own house'])->save();
        $this->place($ring);

        foreach (['01722000009', '01711000007'] as $phone) {
            $this->call_('POST', 'orders', ['method' => 'store', 'name' => 'Moved', 'phone' => $phone, 'address' => 'New road, Sylhet',
                'separate_order' => true, 'items' => [['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]], (string) Str::uuid())->assertCreated();
        }

        $this->assertSame('New road, Sylhet', Customer::query()->where('phone', '01722000009')->value('address'));
        $this->assertSame(['Own house', 'Person 01711000007'], [$colleague->fresh()->address, $colleague->fresh()->name]);

        // Couriers and the panel get what was typed for this order.
        $order = Order::query()->where('customer_id', $colleague->getKey())->sole();
        $this->assertSame(['Moved', 'New road, Sylhet'], [$order->deliveryName(), $order->deliveryAddress()]);
        $path = 'orders/'.$order->order_number;
        $this->call_('GET', $path)->assertJsonPath('data.customer', 'Moved')->assertJsonPath('data.address', 'New road, Sylhet');
        $this->call_('GET', $path.'/edit')->assertJsonPath('data.name', 'Moved')->assertJsonPath('data.address', 'New road, Sylhet');
        $this->assertContains($order->order_number, array_column($this->call_('GET', 'orders?q=Moved')->json('data'), 'number'));
    }

    public function test_a_refused_change_names_its_field_and_changes_nothing(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450));
        $path = 'orders/'.$order->order_number;
        $line = ['item_id' => $order->items()->value('id'), 'quantity' => 1, 'price' => 500];
        $body = ['method' => 'store', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka'];

        $this->call_('POST', $path.'/quote', $body + ['items' => [['price' => 100] + $line]])->assertStatus(422)->assertJsonValidationErrors('items.0.price');
        $this->call_('POST', $path.'/quote', $body + ['items' => [['quantity' => 5000] + $line]])->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');
        $this->call_('PATCH', $path, ['phone' => '123'] + $body + ['items' => [$line]], (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->call_('PATCH', $path, ['method' => 'zero'] + $body + ['items' => [$line]], (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors(['payment_method_id', 'transaction_id']);
        $this->assertEquals(500, $order->fresh()->items()->first()->unit_price);
        $this->assertFalse((bool) $order->fresh()->reseller_zero_condition);
    }

    public function test_an_order_paid_in_advance_asks_only_for_the_extra(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450), zero: true);
        $path = 'orders/'.$order->order_number;
        $body = ['method' => 'zero', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur',
            'items' => [['item_id' => $order->items()->value('id'), 'quantity' => 2, 'price' => 500]]];

        $quote = $this->call_('POST', $path.'/quote', $body)->assertOk()->json('data');
        $this->assertEquals((float) $order->total_amount, $quote['sent']);
        $this->assertGreaterThan(0, $quote['to_send']);
        $this->assertEquals($quote['total'], $quote['sent'] + $quote['to_send']);

        $this->assertEquals([0, 0], [$quote['credit'], $quote['credit_earnings']]);

        $key = (string) Str::uuid();
        $paid = $body + ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01722000001', 'transaction_id' => 'TRX2'];
        $this->call_('PATCH', $path, $paid, $key)->assertCreated();
        $this->call_('PATCH', $path, $paid, $key)->assertOk();
        $this->assertEquals([(float) $order->total_amount, $quote['to_send']], StorefrontPayment::query()->where('order_id', $order->getKey())->orderBy('id')->pluck('amount')->map(fn ($amount): float => (float) $amount)->all());
    }

    public function test_a_packed_booked_or_closed_order_stays_as_it_is(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450));
        $path = 'orders/'.$order->order_number;
        $body = ['method' => 'store', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka', 'items' => [['item_id' => $order->items()->value('id'), 'quantity' => 2, 'price' => 500]]];

        foreach ([['delivery_status' => 'booked'], ['delivery_status' => 'not_booked', 'status' => Order::STATUS_CANCELLED]] as $state) {
            Order::query()->whereKey($order->getKey())->update($state);
            $this->call_('GET', $path)->assertOk()->assertJsonPath('data.can_edit', false);
            $this->call_('GET', $path.'/edit')->assertConflict()->assertJsonPath('error', 'order_locked');
            $this->call_('POST', $path.'/quote', $body)->assertConflict();
            $this->call_('PATCH', $path, $body, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('items');
        }
        $this->assertSame(1, (int) $order->items()->first()->quantity);
    }

    public function test_the_invoice_shows_the_resellers_name_and_never_the_cost(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450), zero: true);
        $order->items()->first()->product->forceFill(['image' => 'products/ring.webp'])->saveQuietly();

        $html = $this->call_('GET', 'orders/'.$order->order_number.'/invoice')->assertOk()->json('data.html');
        // Shown on the panel's address, so a link without the ERP's own address would be broken.
        $this->assertMatchesRegularExpression('#<img src="https?://[^"]+ring\.webp"#', $html);
        $this->assertStringNotContainsString('<img src="/', $html);
        $this->assertStringContainsString('Nokshi Shop', $html);
        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('500', $html);
        $this->assertStringNotContainsString('310', $html);
        $this->assertStringNotContainsString('Order Co', $html);
    }

    public function test_only_the_orders_own_reseller_and_their_staff_open_it(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450));
        $path = 'orders/'.$order->order_number;
        $other = $this->token($this->makeCustomer('01711000005'));
        $body = ['method' => 'store', 'name' => 'Thief', 'phone' => '01722000001', 'address' => 'Dhaka', 'items' => [['item_id' => $order->items()->value('id'), 'quantity' => 1, 'price' => 500]]];

        $this->call_('GET', $path.'/edit', token: $other)->assertNotFound();
        $this->call_('GET', $path.'/invoice', token: $other)->assertNotFound();
        $this->call_('POST', $path.'/quote', $body, token: $other)->assertNotFound();
        $this->call_('PATCH', $path, $body, (string) Str::uuid(), $other)->assertNotFound();

        $staff = $this->makeCustomer('01711000009', null);
        (new ResellerStaff)->forceFill(['company_id' => $this->company->getKey(), 'reseller_customer_id' => $this->reseller->getKey(), 'customer_id' => $staff->getKey(), 'is_active' => true])->save();
        $this->call_('GET', $path.'/edit', token: $this->token($staff->fresh()))->assertOk();
        $this->call_('GET', $path.'/invoice', token: $this->token($staff->fresh()))->assertOk();
    }

    public function test_the_courier_check_says_what_couriers_know_and_asks_them_once(): void
    {
        CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'test-api-key', 'secret_key' => 'test-secret-key'], 'settings' => [], 'is_active' => true,
        ]);
        Http::fake(['*fraud_check/score/*' => Http::response(['total_delivered' => 2, 'total_cancelled' => 8, 'total_fraud_reports' => 1])]);

        $this->call_('POST', 'fraud-check', ['phone' => '123'])->assertStatus(422)->assertJsonValidationErrors('phone');

        foreach (['+8801722000009', '01722000009'] as $phone) {
            $answer = $this->call_('POST', 'fraud-check', ['phone' => $phone])->assertOk()
                ->assertJsonPath('data.phone', '01722000009')->assertJsonPath('data.verdict', 'risky')->assertJsonPath('data.total', 10)
                ->assertJsonPath('data.reports', 1)->assertJsonCount(1, 'data.couriers')->assertJsonPath('data.couriers.0.risky', true);
            $this->assertStringNotContainsString('blacklist', $answer->getContent());
        }
        Http::assertSentCount(1);

        foreach (range(1, 19) as $i) {
            $this->call_('POST', 'fraud-check', ['phone' => '017330000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)])->assertOk();
        }
        $this->call_('POST', 'fraud-check', ['phone' => '01733000099'])->assertStatus(429)->assertJsonPath('error', 'too_many_attempts');
        $this->call_('POST', 'fraud-check', ['phone' => '01722000009'])->assertOk();
    }

    protected function call_(string $method, string $path, array $body = [], ?string $key = null, ?string $token = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token ?? $this->token($this->reseller), 'Idempotency-Key' => $key,
        ]));
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer, false, null)[1];
    }

    protected function place(Product $product, bool $zero = false): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], [['product_id' => $product->getKey(), 'variant_id' => null, 'quantity' => 1, 'price' => 500]], null, $zero ? [
            'payment_method_id' => $this->bkash->getKey(), 'sender' => '01722000001', 'transaction_id' => 'TRX1',
        ] : null)->fresh();
    }

    protected function makeCustomer(string $phone, ?string $status = 'approved'): Customer
    {
        $customer = new Customer(['name' => 'Person '.$phone, 'phone' => $phone, 'is_active' => true]
            + ($status ? ['reseller_status' => $status, 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Nokshi Shop'] : []));
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer->fresh();
    }

    protected function pick(string $name, float $tier, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'RO-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => $tier]],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 20]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        return $product->fresh();
    }
}
