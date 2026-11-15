<?php

namespace Tests\Feature;

use App\Jobs\SendOrderPlacedSmsJob;
use App\Livewire\SmsTemplatesForm;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SmsLog;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderStatusSmsService;
use App\Services\OrderStatusWorkflowService;
use App\Services\SmsTemplateService;
use App\Support\BulkSmsBdPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The SMS a reseller gets about the orders they placed (owner request 2026-11-07: "resellers get no
 * messages; they should for an order, its status changes, approval and the other standard messages").
 * The order's own customer is the reseller's buyer and is not texted; the reseller is, with built-in
 * wording that the owner can replace.
 */
class ResellerOrderSmsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['sms.example.test/*' => Http::response('OK', 200)]);
        // The "placed" message waits in the queue so the items are saved first; here only that job is held back,
        // so a test can create an order and then count exactly the messages it is about.
        Queue::fake([SendOrderPlacedSmsJob::class]);

        $this->company = Company::query()->create([
            'name' => 'Reseller Co', 'slug' => 'reseller-co', 'invoice_prefix' => 'RES', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true,
        ]);
        $this->gateway('8809617643387');
        app(CompanyContext::class)->set($this->company);
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->reseller = Customer::query()->create(['name' => 'Rina', 'business_name' => 'Rina Store', 'phone' => '01799999999']);
    }

    public function test_a_new_reseller_order_texts_the_reseller_and_not_the_buyer(): void
    {
        $order = $this->resellerOrder();

        Queue::assertPushed(SendOrderPlacedSmsJob::class, fn (SendOrderPlacedSmsJob $job): bool => $job->orderId === $order->id);

        app(OrderStatusSmsService::class)->sendPlaced($order->id);

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame('01799999999', $sent[0]['phone']);
        $this->assertSame("Dear Rina Store, we received your order {$order->order_number} for Buyer Bob. Total Tk 200. We will confirm it soon. - Reseller Co", $sent[0]['msg']);

        // A retried job never texts the same order twice.
        app(OrderStatusSmsService::class)->sendPlaced($order->id);
        $this->assertCount(1, $this->sent());
    }

    public function test_each_stage_texts_the_reseller_and_a_customers_own_wording_is_not_used_for_them(): void
    {
        // The customer's "confirmed" wording must not be what a reseller gets.
        $this->write([SmsTemplateService::orderKey(Order::STAGE_CONFIRMED) => 'Customer text :order']);
        $order = $this->resellerOrder();
        $workflow = app(OrderStatusWorkflowService::class);

        $order = $workflow->transition($order, Order::STAGE_CONFIRMED);
        $order = $workflow->transition($order, Order::STAGE_PROCESSING);

        $this->assertSame([
            ['phone' => '01799999999', 'msg' => "Dear Rina Store, your order {$order->order_number} for Buyer Bob is confirmed. - Reseller Co"],
            ['phone' => '01799999999', 'msg' => "Dear Rina Store, your order {$order->order_number} for Buyer Bob is being prepared. - Reseller Co"],
        ], $this->sent());
    }

    public function test_the_owners_own_reseller_wording_replaces_the_built_in_text(): void
    {
        $this->write([SmsTemplateService::resellerKey(SmsTemplateService::orderKey(Order::STAGE_CONFIRMED)) => 'Hi :name, :customer order :order confirmed']);
        $order = $this->resellerOrder();

        $order = app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED);

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame("Hi Rina Store, Buyer Bob order {$order->order_number} confirmed", $sent[0]['msg']);
    }

    public function test_a_masking_sender_id_gets_the_bangla_built_in_text(): void
    {
        // BulkSMSBD sends a masking sender ID's SMS only in Bangla (error 1012).
        $this->gateway('ZamZam');
        $order = $this->resellerOrder();

        app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED);

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertTrue(BulkSmsBdPolicy::hasBangla($sent[0]['msg']));
        $this->assertStringContainsString('Rina Store', $sent[0]['msg']);
        $this->assertStringContainsString('Buyer Bob', $sent[0]['msg']);
        $this->assertStringContainsString("{$order->order_number}", $sent[0]['msg']);
    }

    public function test_nothing_is_sent_to_a_reseller_without_a_phone_or_who_opted_out_and_the_log_says_why(): void
    {
        $order = $this->resellerOrder();
        $this->reseller->forceFill(['phone' => null])->save();
        app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED);

        $this->reseller->forceFill(['phone' => '01799999999', 'opted_out_at' => now()])->save();
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_PROCESSING);

        Http::assertNothingSent();
        $this->assertEqualsCanonicalizing(['no_phone', 'opted_out'], SmsLog::withoutGlobalScopes()->where('order_id', $order->id)->where('kind', SmsLog::KIND_ORDER_STATUS)->pluck('reason')->all());
    }

    public function test_the_switch_that_turns_sms_off_stops_the_reseller_messages_too(): void
    {
        $this->gateway('8809617643387', enabled: false);
        $order = $this->resellerOrder();

        app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_CONFIRMED);

        Http::assertNothingSent();
        $this->assertSame(['sms_off'], SmsLog::withoutGlobalScopes()->where('order_id', $order->id)->where('kind', SmsLog::KIND_ORDER_STATUS)->pluck('reason')->all());
    }

    public function test_the_templates_form_has_a_resellers_tab_that_saves_the_wording(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $key = SmsTemplateService::resellerKey(SmsTemplateService::orderKey(Order::STAGE_SHIPPING));

        Livewire::test(SmsTemplatesForm::class)
            ->assertSee(__('Resellers'))
            ->assertSee(__('Dear :name, your order :order for :customer is on its way. Tracking: :tracking. - :company'))
            ->assertSet('data.sms_reseller_order_shipping', null)
            ->set('data.sms_reseller_order_shipping', 'Order :order of :customer shipped, :tracking')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Order :order of :customer shipped, :tracking', app(SmsTemplateService::class)->body($this->company->id, $key));
    }

    // ---------------------------------------------------------------- helpers

    /** @param array<string, string> $bodies */
    private function write(array $bodies): void
    {
        app(SmsTemplateService::class)->save($this->company->id, $bodies);
    }

    private function gateway(string $senderId, bool $enabled = true): void
    {
        StorefrontSetting::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $this->company->id, 'site_type' => StorefrontSetting::SITE_BLADE],
            ['notification_credentials' => [
                'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
                'sms_api_key' => 'key',
                'sms_sender_id' => $senderId,
                'sms_enabled' => $enabled,
            ]],
        );
    }

    /** A draft order of 200 (2 x 100) a reseller placed for their buyer. */
    private function resellerOrder(): Order
    {
        $buyer = Customer::query()->create(['name' => 'Buyer Bob', 'phone' => '01711111111']);
        $product = Product::query()->create(['name' => 'Reseller Product', 'sku' => 'RES-001', 'price' => 100, 'sale_price' => 100, 'stock' => 0]);
        StockMovement::query()->create(['product_id' => $product->id, 'type' => 'opening', 'quantity' => 5]);
        $order = Order::query()->create(['customer_id' => $buyer->id, 'reseller_customer_id' => $this->reseller->id, 'paid_amount' => 0, 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100]);

        return $order->fresh();
    }

    /** @return list<array{phone: string, msg: string}> */
    private function sent(): array
    {
        return Http::recorded()
            ->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_contains($request->url(), 'sms.example.test'))
            ->map(function (Request $request): array {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return ['phone' => preg_replace('/^88(?=01)/', '', (string) $query['to']), 'msg' => (string) $query['msg']];
            })
            ->values()
            ->all();
    }
}
