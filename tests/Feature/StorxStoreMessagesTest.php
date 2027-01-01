<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Jobs\SendStoreBuyerSmsJob;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\SmsLog;
use App\Models\StockMovement;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\BroadcastService;
use App\Services\OrderStatusWorkflowService;
use App\Services\ResellerOrderPlacementService;
use App\Services\SmsTemplateService;
use App\Services\StorefrontNotificationService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What a reseller's buyer gets from the company's side (owner 2027-01-01): everything in the store's name, never the
 * company's, and a warning with the order number when a panel order for their number has not arrived yet.
 */
class StorxStoreMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01722000009';

    private const STORE_SENDER = '8809617000000';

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
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
            'storx_checkout_verification_enabled' => true, 'storx_buyer_sms_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
            'notification_credentials' => $this->gateway('HiddenBD', self::STORE_SENDER),
        ]);
        app(CompanyContext::class)->set($this->company);
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->key = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL)[1];

        $this->ring = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Ring', 'sku' => 'RING-1', 'price' => 450, 'sale_price' => 450, 'cost_price' => 200,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [['min_qty' => 1, 'price' => 300]], 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $this->ring->getKey(), 'type' => 'opening', 'quantity' => 50]);
        $this->first = $this->reseller('01711000001', 'first', 'First Bazar');
        $this->second = $this->reseller('01711000002', 'second', 'Second Bazar');
    }

    public function test_the_buyer_of_a_panel_order_is_told_each_step_in_the_stores_name_only(): void
    {
        $order = $this->panelOrder($this->first);
        $this->deliverQueued();

        foreach ([Order::STAGE_CONFIRMED, Order::STAGE_PROCESSING, Order::STAGE_SHIPPING, Order::STAGE_DELIVERED] as $stage) {
            $this->travel(6)->minutes();
            app(OrderStatusWorkflowService::class)->transition($order->fresh(), $stage);
            $this->deliverQueued();
        }

        $texts = $this->texts();
        // Placed, confirmed, on the way, delivered; "processing" says nothing.
        $this->assertCount(4, $texts);

        foreach ($texts as $text) {
            $this->assertSame(self::PHONE, $text['phone']);
            $this->assertSame(self::STORE_SENDER, $text['from']);
            $this->assertStringStartsWith('First Bazar: ', $text['msg']);
            $this->assertStringNotContainsString('Hidden', $text['msg']);
            $this->assertStringContainsString($order->order_number, $text['msg']);
        }

        // Cash on delivery: the parcel message says what to pay at the door.
        $this->assertStringContainsString('৳520', $texts[2]['msg']);
        $this->assertSame(4, SmsLog::query()->where('kind', SmsLog::KIND_STORE_BUYER)->where('status', SmsLog::STATUS_SENT)->count());
    }

    public function test_a_cancelled_order_is_told_too_and_a_second_try_of_a_job_sends_nothing_more(): void
    {
        $this->first->update(['reseller_phone' => '01911000000']);
        $order = $this->panelOrder($this->first);
        $this->deliverQueued();
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CANCELLED, 'Changed mind');
        $this->deliverQueued();
        $this->deliverQueued();

        $texts = $this->texts();
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('01911000000', $texts[1]['msg']);
        $this->assertStringNotContainsString('Hidden', $texts[1]['msg']);
    }

    public function test_a_prepaid_order_never_names_an_amount_of_the_resellers(): void
    {
        $order = $this->panelOrder($this->first);
        $order->forceFill(['reseller_zero_condition' => true])->saveQuietly();

        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CONFIRMED);
        $order->forceFill(['delivery_status' => CourierBooking::STATUS_IN_TRANSIT])->save();
        $this->deliverQueued();

        foreach ($this->texts() as $text) {
            $this->assertStringNotContainsString('৳', $text['msg']);
        }
    }

    public function test_nothing_is_sent_while_the_switch_is_off(): void
    {
        $this->company->update(['storx_buyer_sms_enabled' => false]);
        $this->panelOrder($this->first);

        Queue::assertNotPushed(SendStoreBuyerSmsJob::class);
    }

    public function test_without_a_number_sender_nothing_goes_from_the_companys_name(): void
    {
        $this->company->storefrontSetting->update(['notification_credentials' => $this->gateway('HiddenBD', '')]);
        $this->panelOrder($this->first);
        $this->deliverQueued();

        $this->assertSame([], $this->texts());
        $this->assertSame('no_store_sender', SmsLog::query()->where('kind', SmsLog::KIND_STORE_BUYER)->sole()->reason);
        $this->store('POST', 'code', ['phone' => self::PHONE])->assertStatus(422)->assertJsonPath('error', 'sms_unavailable');
        Http::assertSentCount(0);

        // A site whose own sender is a number needs nothing more.
        $this->assertSame('8801700000000', app(StorefrontNotificationService::class)->storeSender(new StorefrontSetting(['notification_credentials' => $this->gateway('8801700000000', '')])));
        $this->assertNull(app(StorefrontNotificationService::class)->storeSender(new StorefrontSetting(['notification_credentials' => [
            'sms_api_url' => 'http://sms.example.test/send?to={phone}&msg={message}&senderid=HiddenBD', 'storx_sms_sender_id' => self::STORE_SENDER,
        ]])));
    }

    public function test_the_code_is_the_stores_own_message_from_the_number_sender(): void
    {
        // The company's wording for its own customers names the company; a store's buyer never gets it.
        app(SmsTemplateService::class)->save((int) $this->company->getKey(), [SmsTemplateService::OTP_CUSTOMER_SIGNUP => 'Your Hidden Supplier OTP is :code']);
        $this->store('POST', 'code', ['phone' => self::PHONE])->assertStatus(202);

        $text = $this->texts()[0];
        $this->assertStringContainsString('Your First Bazar OTP is ', $text['msg']);
        $this->assertSame(self::STORE_SENDER, $text['from']);
    }

    public function test_a_saved_wording_must_keep_the_store_name(): void
    {
        $templates = app(SmsTemplateService::class);
        $key = SmsTemplateService::storeBuyerKey(SmsTemplateService::ORDER_PLACED);

        $this->assertNotNull($templates->problem($key, 'Hidden Supplier: order :order received.'));
        $this->assertNull($templates->problem($key, ':store: order :order received.'));

        // One saved without it anyway is not used.
        $templates->save((int) $this->company->getKey(), [$key => 'Hidden Supplier: order :order received.']);
        $this->panelOrder($this->first);
        $this->deliverQueued();

        $this->assertStringStartsWith('First Bazar: ', $this->texts()[0]['msg']);
    }

    public function test_a_panel_order_that_has_not_arrived_stops_a_new_one_and_shows_its_number(): void
    {
        $order = $this->panelOrder($this->first);

        $proved = $this->prove('first', $order->order_number);
        $this->checkout(['verification' => $proved, 'password' => 'buyer-password-1'])->assertStatus(409)
            ->assertJsonPath('error', 'open_order')->assertJsonPath('number', $order->order_number);
        $this->assertSame(1, Order::query()->count());

        // Still a draft: the other store knows nothing about it and takes the order.
        $this->travel(2)->minutes();
        $this->prove('second', null);

        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CONFIRMED);
        $this->travel(2)->minutes();

        // Confirmed: the buyer now stays with this store.
        $this->store('POST', 'code', ['phone' => self::PHONE], label: 'second')->assertStatus(202);
        $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()], label: 'second')->assertOk()
            ->assertJsonPath('data.other_store.label', 'first')->assertJsonPath('data.open_order', null);

        // On the road it is still open, delivered it is not.
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_SHIPPING);
        $this->travel(2)->minutes();
        $this->prove('first', $order->order_number);
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_DELIVERED);
        $this->travel(2)->minutes();
        $this->checkout(['verification' => $this->prove('first', null), 'password' => 'buyer-password-1', 'quantity' => 2])->assertCreated();
    }

    public function test_a_cancelled_panel_order_warns_nobody(): void
    {
        $order = $this->panelOrder($this->first);
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CANCELLED, 'Fake');

        $this->prove('first', null);
    }

    public function test_a_cart_left_on_a_store_is_reminded_in_the_stores_name(): void
    {
        $this->company->storefrontSetting->update(['abandoned_cart_reminders_enabled' => true, 'abandoned_cart_delay_hours' => 1]);
        $cart = StorefrontCartRecord::withoutGlobalScopes()->create([
            'company_id' => $this->company->getKey(), 'session_id' => 'left', 'items' => [['product_id' => $this->ring->getKey(), 'quantity' => 1]],
            'status' => StorefrontCartRecord::STATUS_ACTIVE, 'phone' => self::PHONE, 'reseller_customer_id' => $this->first->getKey(), 'last_activity_at' => now(),
        ]);
        $this->travel(2)->hours();
        $this->artisan('storefront:send-abandoned-cart-reminders')->assertSuccessful();

        $texts = $this->texts();
        $this->assertCount(1, $texts);
        $this->assertStringStartsWith('First Bazar: ', $texts[0]['msg']);
        $this->assertStringNotContainsString('Hidden', $texts[0]['msg']);
        $this->assertStringNotContainsString('http', $texts[0]['msg']);
        $this->assertSame(self::STORE_SENDER, $texts[0]['from']);
        $this->assertSame(StorefrontCartRecord::STATUS_REMINDED, $cart->fresh()->status);
    }

    public function test_company_broadcasts_leave_out_customers_who_only_bought_from_a_reseller(): void
    {
        $this->panelOrder($this->first);
        $own = Customer::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Direct', 'phone' => '01722000077']);
        $broadcast = Broadcast::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Offer', 'channel' => 'sms', 'audience_type' => 'customers', 'body' => 'Offer']);

        app(BroadcastService::class)->buildRecipients($broadcast);

        $phones = BroadcastRecipient::query()->where('broadcast_id', $broadcast->getKey())->pluck('phone');
        $this->assertContains($own->phone, $phones);
        $this->assertNotContains(self::PHONE, $phones);
    }

    public function test_the_switch_cannot_be_turned_on_while_only_a_name_sender_is_set(): void
    {
        $this->company->update(['storx_buyer_sms_enabled' => false, 'storx_checkout_verification_enabled' => false]);
        $this->company->storefrontSetting->update(['notification_credentials' => $this->gateway('HiddenBD', '')]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ResellerSettings::class)->set('data.storx_buyer_sms_enabled', true)->call('save')->assertHasErrors('data.storx_buyer_sms_enabled');
        $this->assertFalse((bool) $this->company->fresh()->storx_buyer_sms_enabled);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function gateway(string $sender, string $storeSender): array
    {
        return [
            'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
            'sms_api_key' => 'key', 'sms_sender_id' => $sender, 'storx_sms_sender_id' => $storeSender,
        ];
    }

    private function reseller(string $phone, string $label, string $store): Customer
    {
        $reseller = new Customer(['name' => 'Seller', 'phone' => $phone, 'is_active' => true, 'reseller_status' => 'approved', 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => $store]);
        $reseller->company_id = $this->company->getKey();
        $reseller->forceFill(['password' => Hash::make('secret-password'), 'storx_label' => $label, 'reseller_store_name' => $store])->save();
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $this->ring->getKey(), 'is_active' => true, 'price' => 450]);

        return $reseller->fresh();
    }

    private function panelOrder(Customer $reseller): Order
    {
        return app(ResellerOrderPlacementService::class)->place(
            $reseller,
            ['name' => 'Buyer', 'phone' => self::PHONE, 'address' => 'House 1, Mirpur, Dhaka'],
            [['product_id' => $this->ring->getKey(), 'quantity' => 1, 'price' => 450]],
        )->fresh();
    }

    /** Runs the store-customer messages waiting in the faked queue (again is a retried job). */
    private function deliverQueued(): void
    {
        foreach (Queue::pushed(SendStoreBuyerSmsJob::class) as $job) {
            app()->call([$job, 'handle']);
        }
    }

    /** @return list<array{phone: string, msg: string, from: string}> */
    private function texts(): array
    {
        return Http::recorded()
            ->map(fn (array $pair): Request => $pair[0])
            ->map(function (Request $request): array {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return ['phone' => preg_replace('/^88(?=01)/', '', (string) $query['to']), 'msg' => (string) $query['msg'], 'from' => (string) ($query['from'] ?? '')];
            })
            ->values()
            ->all();
    }

    private function store(string $method, string $path, array $body = [], ?string $key = null, string $label = 'first'): TestResponse
    {
        return $this->json($method, '/api/v1/stores/'.$label.($path === '' ? '' : '/'.$path), $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => $key, 'Accept-Language' => 'en',
        ]));
    }

    private function checkout(array $with = []): TestResponse
    {
        $quantity = $with['quantity'] ?? 1;
        unset($with['quantity']);

        return $this->store('POST', 'checkout', $with + [
            'items' => [['slug' => $this->ring->slug, 'quantity' => $quantity]], 'name' => 'Buyer', 'phone' => self::PHONE,
            'address' => 'House 1, Mirpur, Dhaka', 'payment_method' => 'cod', 'expected_total' => 450 * $quantity + 70,
            'return_url' => 'https://first.storx.cc/order/payment', 'cancel_url' => 'https://first.storx.cc/checkout', 'client_ip' => '203.0.113.5',
        ], (string) Str::uuid());
    }

    /** Proves the number on a store and checks which open order it is told about. */
    private function prove(string $label, ?string $open): string
    {
        $this->travel(61)->seconds();
        $this->store('POST', 'code', ['phone' => self::PHONE, 'client_ip' => '203.0.113.'.random_int(30, 90)], label: $label)->assertStatus(202);

        $answer = $this->store('POST', 'code/verify', ['phone' => self::PHONE, 'code' => $this->lastCode()], label: $label)->assertOk();
        $this->assertSame($open, $answer->json('data.open_order.number'));

        return $answer->json('data.verification');
    }

    private function lastCode(): string
    {
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', collect($this->texts())->last()['msg'], $match));

        return $match[1];
    }
}
