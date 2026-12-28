<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerProduct;
use App\Models\ResellerStaff;
use App\Models\StockMovement;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** /api/v1/reseller/*: the StorX reseller panel's API (docs/api/reseller-api.md). */
class ResellerApiTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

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
        Queue::fake();
    }

    public function test_only_a_reseller_panel_key_opens_it_and_that_key_opens_nothing_else(): void
    {
        [, $website] = CompanyApiKey::generate($this->company, 'Site', null, CompanyApiKey::SCOPE_WEBSITE);

        $this->postJson('/api/v1/reseller/login', [])->assertUnauthorized();
        $this->postJson('/api/v1/reseller/login', [], ['Authorization' => 'Bearer '.$website])->assertForbidden()->assertJsonPath('error', 'wrong_key_scope');
        $this->getJson('/api/v1/products', ['Authorization' => 'Bearer '.$this->key])->assertForbidden();
    }

    public function test_login_logout_and_who_is_let_in(): void
    {
        $token = $this->call_('POST', 'login', ['identifier' => '01711000001', 'password' => 'secret-password'])->assertOk()->json('data.token');
        $this->call_('GET', 'me', [], $token)->assertOk()->assertJsonPath('data.role', 'owner');
        $this->call_('POST', 'logout', [], $token)->assertOk();
        $this->call_('GET', 'me', [], $token)->assertUnauthorized();
        $this->call_('GET', 'orders')->assertUnauthorized();

        $this->call_('POST', 'login', ['identifier' => '01711000001', 'password' => 'wrong'])->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');

        $this->makeCustomer('01711000002', 'pending');
        $this->call_('POST', 'login', ['identifier' => '01711000002', 'password' => 'secret-password'])->assertForbidden()->assertJsonPath('error', 'application_pending');
        $this->call_('POST', 'login', ['identifier' => '01711000002', 'password' => 'wrong'])->assertStatus(422);

        $this->makeCustomer('01711000003', null);
        $this->call_('POST', 'login', ['identifier' => '01711000003', 'password' => 'secret-password'])->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
    }

    public function test_a_login_stops_working_when_the_reseller_or_the_module_is_switched_off(): void
    {
        $token = $this->token($this->reseller);
        $this->call_('GET', 'orders', [], $token)->assertOk();

        $this->reseller->forceFill(['reseller_status' => 'rejected'])->save();
        $this->call_('GET', 'orders', [], $token)->assertUnauthorized();

        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();
        $this->company->forceFill(['reseller_module_enabled' => false])->save();
        $this->call_('GET', 'orders', [], $token)->assertForbidden()->assertJsonPath('error', 'reseller_module_disabled');
    }

    public function test_products_show_the_resellers_cost_but_never_the_companys(): void
    {
        $this->pick('Ring', tier: 300, price: 450);
        $this->product('Lamp', tier: 100, price: 200);

        $answer = $this->call_('GET', 'products', [], $this->token())->assertOk()
            ->assertJsonPath('counts', ['all' => 2, 'mine' => 1, 'not_mine' => 1])
            ->assertJsonPath('data.1.name', 'Ring')
            ->assertJsonPath('data.1.cost', 310)
            ->assertJsonPath('data.1.price', 450)
            ->assertJsonPath('data.0.price', null);

        $this->assertStringNotContainsString('cost_price', $answer->getContent());
        $this->assertStringNotContainsString('tier', $answer->getContent());
        $this->call_('GET', 'products?show=not_mine&q=Lamp', [], $this->token())->assertJsonCount(1, 'data');
    }

    public function test_a_price_below_the_cost_changes_nothing(): void
    {
        $product = $this->product('Ring', tier: 300, price: 450);

        $this->call_('PATCH', 'products/'.$product->getKey(), ['in_store' => true, 'price' => 200], $this->token())->assertStatus(422)->assertJsonValidationErrors('price');
        $this->assertSame(0, ResellerProduct::query()->count());

        $this->call_('PATCH', 'products/'.$product->getKey(), ['in_store' => true, 'price' => 500], $this->token())->assertOk()->assertJsonPath('data.price', 500);
        $this->call_('PATCH', 'products/'.$product->getKey(), ['in_store' => true, 'price' => null], $this->token())->assertOk()->assertJsonPath('data.price', 450);
        $this->call_('PATCH', 'products/'.$product->getKey(), ['in_store' => false], $this->token())->assertOk()->assertJsonPath('data.in_store', false);
    }

    public function test_the_quote_is_the_total_the_order_is_saved_with_and_a_repeat_makes_no_second_order(): void
    {
        $product = $this->pick('Ring', tier: 300, price: 450);
        $body = ['method' => 'store', 'address' => 'House 1, Mirpur, Dhaka', 'items' => [['product_id' => $product->getKey(), 'quantity' => 2, 'price' => 500]]];
        $token = $this->token();

        $quote = $this->call_('POST', 'orders/quote', $body, $token)->assertOk()->json('data');
        $this->assertSame(0, Order::query()->count());
        $this->assertEquals(380, $quote['profit']);

        $body += ['name' => 'Buyer', 'phone' => '01722000009'];
        $this->call_('POST', 'orders', $body, $token)->assertStatus(422)->assertJsonPath('error', 'idempotency_key_required');

        $key = (string) Str::uuid();
        $number = $this->call_('POST', 'orders', $body, $token, $key)->assertCreated()->json('data.number');
        $this->call_('POST', 'orders', $body, $token, $key)->assertOk()->assertJsonPath('data.number', $number);
        $this->assertSame(1, Order::query()->count());

        $this->call_('GET', 'orders/'.$number, [], $token)->assertOk()
            ->assertJsonPath('data.stage', 'draft')
            ->assertJsonPath('data.method', 'store')
            ->assertJsonPath('data.address', 'House 1, Mirpur, Dhaka')
            ->assertJsonPath('data.bill.total', $quote['total'])
            ->assertJsonPath('data.collect', $quote['collect'])
            ->assertJsonPath('data.profit', $quote['profit'])
            ->assertJsonPath('data.items.0.price', 500);
        $this->call_('GET', 'orders?stage=draft&q=01722000009', [], $token)->assertJsonCount(1, 'data')->assertJsonPath('counts.draft', 1);
        $this->call_('GET', 'orders?stage=shipping', [], $token)->assertJsonCount(0, 'data')->assertJsonPath('counts.all', 1);
    }

    public function test_orders_paid_in_advance_have_no_profit_and_need_a_payment(): void
    {
        $product = $this->pick('Ring', tier: 300, price: 450);
        $bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'is_active' => true,
        ]);
        $token = $this->token();
        $this->call_('GET', 'order-options', [], $token)->assertOk()->assertJsonPath('data.pay_to.0.id', $bkash->getKey())->assertJsonPath('data.products.0.cost', 310);

        foreach (['own', 'zero'] as $method) {
            $body = ['method' => $method, 'name' => 'Buyer', 'phone' => '01722000009', 'address' => "House 1,\nMirpur, Dhaka", 'parcel_id' => 'P-1', 'separate_order' => true,
                'items' => [['product_id' => $product->getKey(), 'quantity' => 1, 'price' => 500]]];
            $quote = $this->call_('POST', 'orders/quote', $body, $token)->assertOk()->json('data');
            $this->assertNull($quote['profit']);
            $this->assertEquals($method === 'own' ? 500 : 0, $quote['collect']);
            $this->assertEquals($quote['total'], $quote['to_send']);

            $this->call_('POST', 'orders', $body, $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('payment_method_id');

            $number = $this->call_('POST', 'orders', $body + ['payment_method_id' => $bkash->getKey(), 'sender' => '01722000001', 'transaction_id' => 'TRX'.$method], $token, (string) Str::uuid())
                ->assertCreated()->json('data.number');
            $order = $this->call_('GET', 'orders/'.$number, [], $token)->assertOk()
                ->assertJsonPath('data.method', $method)->assertJsonPath('data.payment', 'waiting')->assertJsonPath('data.profit', null)
                ->assertJsonPath('data.address', 'House 1, Mirpur, Dhaka')->json('data');
            $this->assertEquals($quote['total'], $order['bill']['total']);
            $this->assertEquals($quote['collect'], $order['collect']);
        }
    }

    public function test_a_second_order_for_the_same_customer_and_product_today_must_be_said_to_be_separate(): void
    {
        $body = ['method' => 'store', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur, Dhaka',
            'items' => [['product_id' => $this->pick('Ring', tier: 300, price: 450)->getKey(), 'quantity' => 1, 'price' => 500]]];
        $token = $this->token();
        $first = $this->call_('POST', 'orders', $body, $token, (string) Str::uuid())->assertCreated()->json('data.number');

        // A refusal is not remembered: the same request may be sent again with the tick.
        $key = (string) Str::uuid();
        $this->assertStringContainsString($first, $this->call_('POST', 'orders', $body, $token, $key)->assertStatus(422)->assertJsonValidationErrors('separate_order')->getContent());
        $this->assertSame(1, Order::query()->count());
        $this->call_('POST', 'orders', $body + ['separate_order' => true], $token, $key)->assertCreated();
        $this->assertSame(2, Order::query()->count());
    }

    public function test_variations_are_priced_one_by_one(): void
    {
        $product = $this->pick('Lipstick', tier: 80, price: 95);
        $product->forceFill(['has_variants' => true])->save();
        $shade = ProductVariant::query()->create([
            'company_id' => $this->company->getKey(), 'product_id' => $product->getKey(), 'sku' => 'LIP-119',
            'options' => ['Color Code' => '119'], 'sale_price' => 95, 'reseller_suggested_price' => 120, 'reseller_wholesale_rate' => 80,
            'cost_price' => 40, 'stock' => 0, 'is_active' => true,
        ]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'product_variant_id' => $shade->getKey(), 'type' => 'opening', 'quantity' => 50]);
        $path = 'products/'.$product->getKey();

        $this->call_('PATCH', $path, ['in_store' => true, 'option_prices' => [$shade->getKey() => 50]], $this->token())
            ->assertStatus(422)->assertJsonValidationErrors('option_prices.'.$shade->getKey());
        $this->call_('PATCH', $path, ['in_store' => true, 'option_prices' => [$shade->getKey() => 150]], $this->token())
            ->assertOk()->assertJsonPath('data.cost', null)->assertJsonPath('data.options.0.cost', 90)->assertJsonPath('data.options.0.price', 150);
        $this->call_('GET', 'order-options', [], $this->token())->assertJsonPath('data.products.0.options.0.price', 150);
        $this->call_('POST', 'orders/quote', ['method' => 'store', 'items' => [['product_id' => $product->getKey(), 'variant_id' => $shade->getKey(), 'quantity' => 2, 'price' => 150]]], $this->token())
            ->assertOk()->assertJsonPath('data.profit', 120);
    }

    public function test_a_refused_line_names_its_field(): void
    {
        $product = $this->pick('Ring', tier: 300, price: 450);

        $this->call_('POST', 'orders/quote', ['method' => 'store', 'items' => [['product_id' => $product->getKey(), 'quantity' => 1, 'price' => 100]]], $this->token())
            ->assertStatus(422)->assertJsonValidationErrors('items.0.price');
    }

    public function test_a_reseller_never_sees_another_resellers_orders_products_or_accounts(): void
    {
        $product = $this->pick('Ring', tier: 300, price: 450);
        $order = $this->place($product);
        $account = $this->account($this->reseller);
        $other = $this->token($this->makeCustomer('01711000005'));

        $this->call_('GET', 'orders', [], $other)->assertJsonCount(0, 'data')->assertJsonPath('counts.all', 0);
        $this->call_('GET', 'orders/'.$order->order_number, [], $other)->assertNotFound();
        $this->call_('GET', 'order-options', [], $other)->assertJsonCount(0, 'data.customers');
        $this->call_('GET', 'products', [], $other)->assertJsonPath('data.0.in_store', false);
        $this->call_('GET', 'money', [], $other)->assertJsonCount(0, 'data.accounts')->assertJsonCount(0, 'data.statement');
        $this->call_('POST', 'withdrawals', ['amount' => 1000, 'account_id' => $account->getKey()], $other, (string) Str::uuid())->assertStatus(422);
        $this->assertSame(0, ResellerPayoutRequest::query()->count());
    }

    public function test_staff_take_orders_but_never_see_money_prices_or_profit(): void
    {
        $product = $this->pick('Ring', tier: 300, price: 450);
        $order = $this->place($product);
        $staff = $this->token($this->makeStaff());

        $this->call_('GET', 'me', [], $staff)->assertOk()->assertJsonPath('data.role', 'staff');
        $this->call_('GET', 'orders/'.$order->order_number, [], $staff)->assertOk()->assertJsonPath('data.profit', null);

        $body = ['method' => 'store', 'address' => 'Dhaka', 'items' => [['product_id' => $product->getKey(), 'quantity' => 1, 'price' => 500]]];
        $this->call_('POST', 'orders/quote', $body, $staff)->assertOk()->assertJsonPath('data.profit', null)->assertJsonPath('data.lines.0.profit', null);
        $this->call_('POST', 'orders/quote', $body, $this->token())->assertOk()->assertJsonPath('data.profit', 190)->assertJsonPath('data.lines.0.profit', 190);

        foreach (['dashboard', 'money', 'products'] as $path) {
            $this->call_('GET', $path, [], $staff)->assertForbidden()->assertJsonPath('error', 'owner_only');
        }

        $this->call_('POST', 'withdrawals', ['amount' => 1000], $staff, (string) Str::uuid())->assertForbidden();
        $this->call_('PATCH', 'products/'.$product->getKey(), ['in_store' => false], $staff)->assertForbidden();
    }

    public function test_money_matches_the_portals_balances_and_a_withdrawal_goes_out_once(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450));
        $order->resellerCommission->update(['status' => ResellerCommission::STATUS_PAYABLE, 'amount' => 5000]);
        $account = $this->account($this->reseller);
        $token = $this->token();

        $answer = $this->call_('GET', 'money', [], $token)->assertOk();
        $this->assertEquals(app(ResellerCommissionService::class)->balances($this->reseller)['available'], $answer->json('data.available'));
        $this->assertStringNotContainsString('01712345678', $answer->getContent());

        $this->call_('POST', 'withdrawals', ['amount' => 0.001, 'account_id' => $account->getKey()], $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->call_('POST', 'withdrawals', ['amount' => 5001, 'account_id' => $account->getKey()], $token, (string) Str::uuid())->assertStatus(422)->assertJsonValidationErrors('amount');

        $key = (string) Str::uuid();
        $body = ['amount' => 2000, 'account_id' => $account->getKey()];
        $this->call_('POST', 'withdrawals', $body, $token, $key)->assertCreated();
        $this->call_('POST', 'withdrawals', $body, $token, $key)->assertOk();
        $this->assertSame(1, ResellerPayoutRequest::query()->count());
        $this->assertSame('01712345678', ResellerPayoutRequest::query()->sole()->account_details);
        $this->call_('GET', 'money', [], $token)->assertJsonPath('data.available', 3000)->assertJsonPath('data.in_process', 2000);
    }

    public function test_the_dashboard_counts_this_years_months(): void
    {
        $order = $this->place($this->pick('Ring', tier: 300, price: 450));
        $order->forceFill(['status' => Order::STATUS_CONFIRMED])->saveQuietly();
        $month = $order->order_date->month - 1;

        $data = $this->call_('GET', 'dashboard', [], $this->token())->assertOk()
            ->assertJsonPath('data.listed', 1)->assertJsonCount(1, 'data.orders')->json('data');
        $this->assertEquals($order->fresh('items')->buyerTotal(), $data['year']['sales']['total']);
        $this->assertEquals($order->resellerCommission->amount, $data['year']['profit']['months'][$month]);
    }

    protected function call_(string $method, string $path, array $body = [], ?string $token = null, ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key,
        ]));
    }

    protected function token(?Customer $customer = null): string
    {
        return StorefrontCustomerToken::issue($customer ?? $this->reseller, false, null)[1];
    }

    protected function place(Product $product): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], [['product_id' => $product->getKey(), 'variant_id' => null, 'quantity' => 1, 'price' => 500]]);
    }

    protected function account(Customer $reseller): ResellerPayoutAccount
    {
        $account = new ResellerPayoutAccount(['method' => 'bkash', 'account_details' => '01712345678']);
        $account->forceFill(['customer_id' => $reseller->getKey(), 'company_id' => $this->company->getKey(), 'is_default' => true])->save();

        return $account;
    }

    protected function makeStaff(): Customer
    {
        $staff = $this->makeCustomer('01711000009', null);
        (new ResellerStaff)->forceFill([
            'company_id' => $this->company->getKey(), 'reseller_customer_id' => $this->reseller->getKey(), 'customer_id' => $staff->getKey(), 'is_active' => true,
        ])->save();

        return $staff->fresh();
    }

    protected function makeCustomer(string $phone, ?string $status = 'approved'): Customer
    {
        $customer = new Customer(['name' => 'Person '.$phone, 'phone' => $phone, 'is_active' => true]
            + ($status ? ['reseller_status' => $status, 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop'] : []));
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer->fresh();
    }

    protected function product(string $name, float $tier, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'RO-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => $tier]],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 20]);

        return $product->fresh();
    }

    protected function pick(string $name, float $tier, float $price): Product
    {
        $product = $this->product($name, $tier, $price);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        return $product;
    }
}
