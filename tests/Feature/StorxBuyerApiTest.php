<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\OrderBuyerService;
use App\Services\StorefrontCustomerSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The buyers of resellers' StorX stores: the SMS code, one order a day, the first store, and their accounts. */
class StorxBuyerApiTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01722000009';

    private const PASSWORD = 'buyer-password-1';

    protected Company $company;

    protected Customer $first;

    protected Customer $second;

    protected Product $ring;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(6, 0));
        Queue::fake();
        Http::fake(['sms.example.test/*' => Http::response('OK')]);

        $this->company = Company::query()->create([
            'name' => 'Hidden Supplier', 'slug' => 'hidden', 'domain' => 'hidden.example.test', 'domain_verified' => true, 'invoice_prefix' => 'HID',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true, 'storx_checkout_verification_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
            'notification_credentials' => ['sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}', 'sms_api_key' => 'key', 'sms_sender_id' => 'HID', 'storx_sms_sender_id' => '8809617000000'],
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->key = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL)[1];

        $this->ring = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Ring', 'sku' => 'RING-1', 'price' => 450, 'sale_price' => 450, 'cost_price' => 200,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => 300]], 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $this->ring->getKey(), 'type' => 'opening', 'quantity' => 50]);
        $this->first = $this->reseller('01711000001', 'first', 'First Bazar');
        $this->second = $this->reseller('01711000002', 'second', 'Second Bazar');
    }

    public function test_while_the_switch_is_off_a_store_takes_orders_as_before(): void
    {
        $this->company->update(['storx_checkout_verification_enabled' => false]);

        $this->store('GET', '')->assertOk()->assertJsonPath('data.buyer', ['verification' => false, 'accounts' => false]);
        $this->store('POST', 'code', ['phone' => self::PHONE])->assertNotFound()->assertJsonPath('error', 'not_offered');
        $this->checkout()->assertCreated()->assertJsonMissingPath('data.login');
        $this->checkout(['quantity' => 2])->assertCreated();
        Http::assertSentCount(0);
    }

    public function test_an_order_needs_the_code_sent_to_its_number(): void
    {
        $this->store('GET', '')->assertOk()->assertJsonPath('data.buyer', ['verification' => true, 'accounts' => true]);
        $this->checkout()->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');
        $this->checkout(['verification' => 'made-up'])->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');

        $this->store('POST', 'code', ['phone' => '+880 1722-000009'])->assertStatus(202)->assertJsonPath('data.expires_in_minutes', 3);
        // The text carries the store's own name, never the company's.
        $text = urldecode((string) parse_url(Http::recorded()->last()[0]->url(), PHP_URL_QUERY));
        $this->assertStringContainsString('First Bazar', $text);
        $this->assertStringNotContainsString('Hidden', $text);
        $code = $this->lastCode();

        $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $code === '000000' ? '111111' : '000000'])->assertStatus(422)->assertJsonPath('error', 'code_invalid');
        $proved = $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $code])->assertOk()
            ->assertJsonPath('data.has_account', false)->assertJsonPath('data.ordered_today', false)->assertJsonPath('data.other_store', null)->json('data.verification');

        // The pass is for this number on this store only.
        $this->checkout(['verification' => $proved, 'phone' => '01722000010', 'password' => self::PASSWORD])->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');
        $this->checkout(['verification' => $proved, 'password' => self::PASSWORD], 'second')->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');
        // A new number chooses a password, and the account is made with the order.
        $this->checkout(['verification' => $proved])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertSame(0, Order::query()->count());
        $login = $this->checkout(['verification' => $proved, 'password' => self::PASSWORD])->assertCreated()->assertJsonPath('data.status', 'placed')->json('data.login');

        $buyer = Customer::query()->where('phone', self::PHONE)->sole();
        $this->assertTrue(Hash::check(self::PASSWORD, $buyer->password));
        $this->assertSame($this->first->getKey(), (int) StorefrontCustomerToken::findLive($login['token'])->store_reseller_id);
        // Used up.
        $this->checkout(['verification' => $proved, 'quantity' => 3])->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');
    }

    public function test_one_order_a_day_from_one_number(): void
    {
        $this->order();
        $again = $this->prove();
        $this->checkout(['verification' => $again, 'quantity' => 2])->assertStatus(422)->assertJsonPath('error', 'ordered_today');
        $this->checkout(['verification' => $again])->assertStatus(422)->assertJsonPath('error', 'ordered_today');

        // A cancelled order still counts for the day.
        Order::query()->sole()->update(['status' => Order::STATUS_CANCELLED]);
        $this->checkout(['verification' => $again, 'quantity' => 2])->assertStatus(422)->assertJsonPath('error', 'ordered_today');
        $this->assertSame(1, Order::query()->count());

        $this->travel(1)->days();
        $this->checkout(['verification' => $this->prove(), 'quantity' => 2])->assertCreated();
    }

    public function test_an_order_from_the_resellers_panel_does_not_count_and_is_not_the_buyers_to_see(): void
    {
        $login = $this->order();
        Order::query()->sole()->update(['order_date' => now()->subDay()->toDateString()]);
        $panel = $this->panelOrder($this->first, 'Buyer', self::PHONE, 'House 1, Mirpur, Dhaka');

        $this->checkout(['verification' => $this->prove(), 'quantity' => 2])->assertCreated();
        $numbers = $this->account('GET', 'account/orders', $login)->assertOk()->json('data.*.number');
        $this->assertCount(2, $numbers);
        $this->assertNotContains($panel->order_number, $numbers);
        $this->account('GET', 'account/orders/'.$panel->order_number, $login)->assertNotFound();
    }

    public function test_a_buyer_stays_with_the_store_they_first_bought_from(): void
    {
        $this->order();
        $this->travel(1)->days();

        $proved = $this->prove('second', $this->assertOtherStore('first'));
        $this->checkout(['verification' => $proved], 'second')->assertStatus(409)->assertJsonPath('error', 'other_store')->assertJsonPath('label', 'first');
        $this->assertSame(1, Order::query()->count());

        // The store closed: the buyer is free.
        $this->first->update(['is_active' => false]);
        $this->checkout(['verification' => $proved], 'second')->assertCreated();
    }

    public function test_the_tie_ends_after_180_days_and_a_cancelled_order_ties_nobody(): void
    {
        $this->order();
        $this->travel(181)->days();
        $this->checkout(['verification' => $this->prove('second'), 'quantity' => 2], 'second')->assertCreated();

        Order::query()->where('reseller_customer_id', $this->second->getKey())->update(['status' => Order::STATUS_CANCELLED]);
        $this->travel(1)->days();
        $this->checkout(['verification' => $this->prove('first')])->assertCreated();
    }

    public function test_a_login_made_on_a_store_works_there_and_nowhere_else(): void
    {
        $token = $this->order()['token'];
        $login = ['token' => $token];

        $this->account('GET', 'account/orders', $login)->assertOk()->assertJsonPath('customer.name', 'Buyer')->assertJsonPath('data.0.total', 520);
        $number = Order::query()->sole()->order_number;
        $this->account('GET', 'account/orders/'.$number, $login)->assertOk()->assertJsonPath('data.lines.0.name', 'Ring')->assertJsonPath('data.delivery', 70);

        $this->account('GET', 'account/orders', $login, 'second')->assertStatus(401);
        $headers = ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token];
        $this->json('GET', '/api/v1/reseller/me', [], $headers)->assertStatus(401);
        // The website's account area asks the same session, with no store: refused too.
        $request = Request::create('/');
        $request->headers->set(StorefrontCustomerSession::HEADER, $token);
        $this->assertNull(app(StorefrontCustomerSession::class)->resolve($request));
        $this->assertNotNull(app(StorefrontCustomerSession::class)->resolve($request, $this->first->getKey()));
        // And the other way: a login from elsewhere does not open a store account.
        $panelToken = StorefrontCustomerToken::issue(Customer::query()->where('phone', self::PHONE)->sole())[1];
        $this->account('GET', 'account/orders', ['token' => $panelToken])->assertStatus(401);

        $this->account('POST', 'logout', $login)->assertOk();
        $this->account('GET', 'account/orders', $login)->assertStatus(401);
        $this->store('POST', 'login', ['phone' => self::PHONE, 'password' => 'wrong-password'])->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
        $this->store('POST', 'login', ['phone' => self::PHONE, 'password' => self::PASSWORD])->assertOk()->assertJsonPath('data.name', 'Buyer');
    }

    public function test_a_forgotten_password_says_when_the_number_is_not_registered_at_this_store(): void
    {
        $this->order();
        Http::assertSentCount(1);

        foreach (['01999999999' => 'first', self::PHONE => 'second'] as $phone => $label) {
            $this->store('POST', 'code', ['phone' => (string) $phone, 'purpose' => 'reset'], label: $label)->assertStatus(422)->assertJsonPath('error', 'not_registered');
        }

        Http::assertSentCount(1);
        $this->travel(2)->minutes();
        $this->store('POST', 'code', ['phone' => self::PHONE, 'purpose' => 'reset'])->assertStatus(202);
        $proved = $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()])->assertOk()->assertJsonPath('data.has_account', true)->json('data.verification');
        $old = StorefrontCustomerToken::query()->count();
        $this->store('POST', 'account', ['phone' => self::PHONE, 'verification' => $proved, 'password' => 'another-password'])->assertCreated()->assertJsonPath('data.phone', self::PHONE);
        $this->assertSame(1, StorefrontCustomerToken::query()->count(), 'the other logins ended, '.$old.' before');
        $this->store('POST', 'login', ['phone' => self::PHONE, 'password' => 'another-password'])->assertOk();
    }

    public function test_an_account_can_be_made_without_ordering(): void
    {
        $this->store('POST', 'code', ['phone' => self::PHONE, 'purpose' => 'signup'])->assertStatus(202);
        $proved = $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()])->assertOk()->json('data.verification');
        $this->store('POST', 'account', ['phone' => self::PHONE, 'verification' => $proved, 'password' => self::PASSWORD])->assertStatus(422)->assertJsonValidationErrors('name');
        $token = $this->store('POST', 'account', ['phone' => self::PHONE, 'verification' => $proved, 'name' => 'New Person', 'password' => self::PASSWORD])->assertCreated()->json('data.token');
        $this->account('GET', 'account/orders', ['token' => $token])->assertOk()->assertJsonCount(0, 'data');
        $this->store('POST', 'account', ['phone' => self::PHONE, 'verification' => $proved, 'name' => 'X', 'password' => self::PASSWORD])->assertStatus(422)->assertJsonPath('error', 'phone_not_verified');
    }

    public function test_codes_are_limited_for_a_number_and_for_a_visitor(): void
    {
        foreach (range(1, 6) as $i) {
            $this->store('POST', 'code', ['phone' => self::PHONE, 'client_ip' => '203.0.113.'.$i])->assertStatus(202);
            $this->travel(61)->seconds();
        }

        $this->store('POST', 'code', ['phone' => self::PHONE, 'client_ip' => '203.0.113.20'])->assertStatus(429)->assertJsonPath('error', 'too_many_codes');
        Http::assertSentCount(6);

        foreach (range(1, 10) as $i) {
            $this->store('POST', 'code', ['phone' => '017220001'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'client_ip' => '203.0.113.99'])->assertStatus(202);
        }

        $this->store('POST', 'code', ['phone' => '01722000199', 'client_ip' => '203.0.113.99'])->assertStatus(429);
        Http::assertSentCount(16);
    }

    public function test_one_reseller_never_sees_what_was_typed_for_another(): void
    {
        $this->order();
        $mine = Order::query()->sole();
        $theirs = $this->panelOrder($this->second, 'Other Name', self::PHONE, 'Their Road, Sylhet');
        // The store order is saved again after the other reseller typed the same number.
        $mine->refresh()->update(['status' => 'confirmed']);

        $mine->refresh();
        $this->assertSame(['Buyer', 'House 1, Mirpur, Dhaka'], [$mine->deliveryName(), $mine->deliveryAddress()]);
        $this->assertSame(['Other Name', 'Their Road, Sylhet'], [$theirs->fresh()->deliveryName(), $theirs->fresh()->deliveryAddress()]);

        foreach ([[$this->first, 'Buyer', 'Other'], [$this->second, 'Other Name', 'Buyer']] as [$reseller, $own, $foreign]) {
            $headers = ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => StorefrontCustomerToken::issue($reseller)[1]];
            $list = $this->json('GET', '/api/v1/reseller/customers', [], $headers)->assertOk()->assertJsonPath('data.0.name', $own);
            $this->assertStringNotContainsString($foreign, $list->getContent());
            $this->json('GET', '/api/v1/reseller/customers?q='.urlencode($foreign), [], $headers)->assertOk()->assertJsonCount(0, 'data');
            $this->json('GET', '/api/v1/reseller/customers?q='.urlencode($own), [], $headers)->assertOk()->assertJsonCount(1, 'data');
            $orders = $this->json('GET', '/api/v1/reseller/orders', [], $headers)->assertOk();
            $this->assertStringNotContainsString($foreign, $orders->getContent());
        }

        $headers = ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => StorefrontCustomerToken::issue($this->first)[1]];
        $detail = $this->json('GET', '/api/v1/reseller/orders/'.$mine->order_number, [], $headers)->assertOk()->getContent();
        $this->assertStringNotContainsString('Sylhet', $detail);
        $this->json('GET', '/api/v1/reseller/orders/'.$theirs->order_number, [], $headers)->assertNotFound();
    }

    // ------------------------------------------------------------------ helpers

    private function reseller(string $phone, string $label, string $store): Customer
    {
        $reseller = new Customer(['name' => 'Seller', 'phone' => $phone, 'is_active' => true, 'reseller_status' => 'approved', 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => $store]);
        $reseller->company_id = $this->company->getKey();
        $reseller->forceFill(['password' => Hash::make('secret-password'), 'storx_label' => $label, 'reseller_store_name' => $store])->save();
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $this->ring->getKey(), 'is_active' => true, 'price' => 450]);

        return $reseller->fresh();
    }

    private function panelOrder(Customer $reseller, string $name, string $phone, string $address): Order
    {
        [$buyer, $typed] = app(OrderBuyerService::class)->resolve(['name' => $name, 'phone' => $phone, 'address' => $address], source: 'other', restamp: false);

        return Order::query()->create($typed + [
            'company_id' => $this->company->getKey(), 'customer_id' => $buyer->getKey(), 'reseller_customer_id' => $reseller->getKey(),
            'status' => 'draft', 'source' => 'reseller',
        ])->fresh();
    }

    private function store(string $method, string $path, array $body = [], ?string $key = null, string $label = 'first'): TestResponse
    {
        return $this->json($method, '/api/v1/stores/'.$label.($path === '' ? '' : '/'.$path), $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => $key, 'Accept-Language' => 'en',
        ]));
    }

    /** @param  array{token: string}  $login */
    private function account(string $method, string $path, array $login, string $label = 'first'): TestResponse
    {
        return $this->json($method, '/api/v1/stores/'.$label.'/'.$path, [], ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $login['token']]);
    }

    private function checkout(array $with = [], string $label = 'first'): TestResponse
    {
        $quantity = $with['quantity'] ?? 1;
        unset($with['quantity']);

        return $this->store('POST', 'checkout', $with + [
            'items' => [['slug' => $this->ring->slug, 'quantity' => $quantity]], 'name' => 'Buyer', 'phone' => self::PHONE,
            'address' => 'House 1, Mirpur, Dhaka', 'payment_method' => 'cod', 'expected_total' => 450 * $quantity + 70,
            'return_url' => 'https://'.$label.'.storx.cc/order/payment', 'cancel_url' => 'https://'.$label.'.storx.cc/checkout', 'client_ip' => '203.0.113.5',
        ], (string) Str::uuid(), $label);
    }

    /** The pass a buyer gets for proving the number, asking for a new code if one was just sent. */
    private function prove(string $label = 'first', ?string $pass = null): string
    {
        if ($pass !== null) {
            return $pass;
        }

        $this->travel(61)->seconds();
        $this->store('POST', 'code', ['phone' => self::PHONE, 'client_ip' => '203.0.113.'.random_int(30, 90)], label: $label)->assertStatus(202);

        return $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()], label: $label)->assertOk()->json('data.verification');
    }

    /** Proves the number on the second store and checks that it is told where this buyer belongs. */
    private function assertOtherStore(string $home): string
    {
        $this->store('POST', 'code', ['phone' => self::PHONE], label: 'second')->assertStatus(202);

        return $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()], label: 'second')->assertOk()
            ->assertJsonPath('data.other_store.label', $home)->json('data.verification');
    }

    /** A first order on the first store, with its account. @return array{token: string} */
    private function order(): array
    {
        $this->store('POST', 'code', ['phone' => self::PHONE])->assertStatus(202);
        $proved = $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()])->assertOk()->json('data.verification');

        return $this->checkout(['verification' => $proved, 'password' => self::PASSWORD])->assertCreated()->json('data.login');
    }

    private function lastCode(): string
    {
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', urldecode((string) parse_url(Http::recorded()->last()[0]->url(), PHP_URL_QUERY)), $match));

        return $match[1];
    }
}
