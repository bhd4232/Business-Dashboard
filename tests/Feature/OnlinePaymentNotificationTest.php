<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\SmsTemplate;
use App\Models\StockMovement;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OnlinePaymentAlertService;
use App\Services\OrderStatusSmsService;
use App\Services\ResellerOwnCourierService;
use App\Services\SmsTemplateService;
use App\Services\StorefrontOrderPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Money a website customer pays online (owner request 2026-12-16, audited 2026-12-17): the order carries it in its
 * Payments History, the staff get one "Payment received online" alert after the order is saved, and the customer's
 * SMS can say what is paid and what is still due. Orders paid before the fix are repaired by
 * `orders:record-online-payments`.
 */
class OnlinePaymentNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private StorefrontSetting $setting;

    private Product $product;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['sms.example.test/*' => Http::response('OK', 200)]);
        Queue::fake();

        $this->company = Company::query()->create(['name' => 'Pay Co', 'slug' => 'pay-co', 'invoice_prefix' => 'PAY', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->setting = StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'is_published' => true,
            'new_customer_delivery_advance_enabled' => false,
            'notification_credentials' => [
                'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
                'sms_api_key' => 'key',
                'sms_sender_id' => 'PAY',
            ],
            'notification_settings' => ['sms_enabled' => true],
        ]);
        $this->product = Product::query()->create(['name' => 'Lipstick', 'sku' => 'LIP-1', 'price' => 540, 'sale_price' => 540, 'stock' => 0]);
        StockMovement::query()->create(['product_id' => $this->product->getKey(), 'type' => 'opening', 'quantity' => 20]);
    }

    public function test_the_online_advance_is_in_the_payments_history_and_the_due_is_the_rest(): void
    {
        $order = Order::query()->findOrFail($this->placePaid(110)->getKey());

        $row = $order->payments()->sole();
        $this->assertSame('110.00', (string) $row->amount);
        $this->assertSame(OrderPayment::TYPE_ADVANCE, $row->type);
        $this->assertNull($row->account_id, 'Online money is in no money account of the shop yet.');
        $this->assertStringContainsString('[payment #', $row->note);
        $this->assertSame('650.00', (string) $order->total_amount);
        $this->assertSame('110.00', (string) $order->paid_amount);
        $this->assertSame('540.00', (string) $order->due_amount);
        $this->assertEqualsWithDelta(540.0, $order->courierCodAmount(), 0.001);

        // A later payment adds to the advance instead of wiping it.
        $this->actingAs($this->owner);
        OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_PARTIAL, 'method' => 'cash', 'amount' => 90]);
        $order->refresh();
        $this->assertSame('200.00', (string) $order->paid_amount);
        $this->assertSame('450.00', (string) $order->due_amount);
        $this->assertEqualsWithDelta(450.0, $order->courierCodAmount(), 0.001);
    }

    public function test_a_full_online_payment_is_one_final_row_and_nothing_is_due(): void
    {
        $order = Order::query()->findOrFail($this->placePaid(650)->getKey());

        $this->assertSame(OrderPayment::TYPE_FINAL, $order->payments()->sole()->type);
        $this->assertSame('650.00', (string) $order->paid_amount);
        $this->assertSame('0.00', (string) $order->due_amount);
        $this->assertEqualsWithDelta(0.0, $order->courierCodAmount(), 0.001);
    }

    public function test_placing_the_same_paid_checkout_twice_records_the_money_once(): void
    {
        $payment = $this->checkoutPayment(110);
        $service = app(StorefrontOrderPlacementService::class);

        $first = $service->placePaidCheckout($payment);
        $second = $service->placePaidCheckout($payment->fresh());

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, OrderPayment::query()->count());
        $this->assertCount(1, $this->paymentAlerts());
    }

    public function test_the_staff_are_told_once_with_the_amount_and_what_is_still_due(): void
    {
        $this->placePaid(110);

        $alerts = $this->paymentAlerts();
        $this->assertCount(1, $alerts);
        $text = json_encode($alerts->first()->data);
        $this->assertStringContainsString('Tk 110 received online', $text);
        $this->assertStringContainsString('Still due: Tk 540', $text);
    }

    public function test_a_payment_typed_by_staff_or_paid_from_a_resellers_balance_is_not_announced_as_money_received(): void
    {
        $order = $this->placePaid(110);
        $this->assertCount(1, $this->paymentAlerts());

        // Staff typing a payment.
        $this->actingAs($this->owner);
        OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_PARTIAL, 'method' => 'cash', 'amount' => 40]);
        Auth::logout();

        // A row with no signed-in staff user that moves no new money (a reseller's deposit used for the order).
        OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_ADVANCE, 'method' => OrderPayment::METHOD_RESELLER_BALANCE, 'amount' => 30]);

        $this->assertCount(1, $this->paymentAlerts());
    }

    public function test_no_alert_is_sent_when_the_payment_is_rolled_back(): void
    {
        $order = $this->plainOrder();

        try {
            DB::transaction(function () use ($order): void {
                $payment = OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_ADVANCE, 'method' => 'other', 'amount' => 100]);
                app(OnlinePaymentAlertService::class)->afterCommit($payment);

                throw new RuntimeException('Something later failed.');
            });
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertSame(0, OrderPayment::query()->count());
        $this->assertCount(0, $this->paymentAlerts());
    }

    public function test_a_resellers_online_advance_is_announced_once(): void
    {
        $order = $this->plainOrder();
        $payment = StorefrontPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'order_id' => $order->getKey(),
            'gateway' => 'zinipay',
            'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE,
            'amount' => 200,
            'status' => StorefrontPayment::STATUS_COMPLETED,
            'transaction_id' => 'TRX-1',
        ]);

        app(ResellerOwnCourierService::class)->recordOnlinePayment($payment);
        app(ResellerOwnCourierService::class)->recordOnlinePayment($payment->fresh());

        $this->assertSame(1, OrderPayment::query()->count());
        $this->assertCount(1, $this->paymentAlerts());
    }

    public function test_the_customer_sms_can_show_the_paid_and_the_due_amount(): void
    {
        SmsTemplate::query()->create(['company_id' => $this->company->getKey(), 'key' => SmsTemplateService::ORDER_PLACED, 'body' => 'Total :total, paid :paid, due :due']);
        $order = $this->placePaid(110);

        app(OrderStatusSmsService::class)->sendPlaced($order->getKey());

        $sent = Http::recorded()->map(fn (array $pair) => urldecode($pair[0]->url()))->filter(fn (string $url): bool => str_contains($url, 'sms.example.test'));
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Total 650, paid 110, due 540', $sent->first());
    }

    // ---------------------------------------------------------------- orders paid before the fix

    public function test_the_backfill_only_shows_without_apply_and_repairs_an_old_order_with_apply(): void
    {
        $order = $this->oldStyleOrder(110);

        $this->artisan('orders:record-online-payments')->assertSuccessful();
        $this->assertSame(0, OrderPayment::query()->count(), 'Without --apply nothing is written.');

        $this->artisan('orders:record-online-payments --apply')->assertSuccessful();
        $order->refresh();
        $row = $order->payments()->sole();
        $this->assertSame('110.00', (string) $row->amount);
        $this->assertSame($order->order_date->toDateString(), $row->paid_at->toDateString());
        // The order's money does not move: the history now explains the paid amount it already had.
        $this->assertSame('110.00', (string) $order->paid_amount);
        $this->assertSame('540.00', (string) $order->due_amount);
        $this->assertCount(0, $this->paymentAlerts(), 'The repair is not news for the staff.');

        // Safe to run again, and a later payment now adds to the advance.
        $this->artisan('orders:record-online-payments --apply')->assertSuccessful();
        $this->assertSame(1, $order->payments()->count());
        $this->actingAs($this->owner);
        OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_PARTIAL, 'method' => 'cash', 'amount' => 90]);
        $this->assertSame('450.00', (string) $order->fresh()->due_amount);
    }

    public function test_the_backfill_leaves_an_order_alone_when_the_history_does_not_match_exactly(): void
    {
        // Staff already typed the advance in by hand: the history holds it, so adding the online row would count it twice.
        $typed = $this->oldStyleOrder(110);
        $this->actingAs($this->owner);
        OrderPayment::query()->create(['order_id' => $typed->getKey(), 'type' => OrderPayment::TYPE_ADVANCE, 'method' => 'cash', 'amount' => 110]);
        Auth::logout();

        // A later payment already dropped the advance: paid 90 instead of 200. A person decides, not the command.
        $dropped = $this->oldStyleOrder(110);
        OrderPayment::query()->create(['order_id' => $dropped->getKey(), 'type' => OrderPayment::TYPE_PARTIAL, 'method' => 'cash', 'amount' => 90]);

        $this->artisan('orders:record-online-payments --apply')
            ->expectsOutputToContain('to check by hand 2')
            ->assertSuccessful();

        $this->assertSame(1, $typed->payments()->count());
        $this->assertSame('110.00', (string) $typed->fresh()->paid_amount);
        $this->assertSame(1, $dropped->payments()->count());
        $this->assertSame('90.00', (string) $dropped->fresh()->paid_amount);
    }

    // ---------------------------------------------------------------- helpers

    private function checkoutPayment(float $amount): StorefrontPayment
    {
        return StorefrontPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'storefront_setting_id' => $this->setting->getKey(),
            'gateway' => 'zinipay',
            'purpose' => $amount >= 650 ? StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE : StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY,
            'amount' => $amount,
            'status' => StorefrontPayment::STATUS_COMPLETED,
            'transaction_id' => 'TRX-'.uniqid(),
            'checkout_data' => [
                'name' => 'Buyer', 'phone' => '+8801700111222', 'email' => '', 'address' => 'Mirpur', 'delivery_area' => 'inside', 'shipping_fee' => 110,
                'items' => [['product_id' => $this->product->getKey(), 'product_variant_id' => null, 'variant_label' => null, 'quantity' => 1, 'unit_price' => 540, 'unit_cost' => 300]],
            ],
        ]);
    }

    private function placePaid(float $amount): Order
    {
        return app(StorefrontOrderPlacementService::class)->placePaidCheckout($this->checkoutPayment($amount));
    }

    /** An order as the code before 2026-12-16 left it: paid_amount set, no Payments History row. */
    private function oldStyleOrder(float $amount): Order
    {
        $order = $this->placePaid($amount);
        DB::table('order_payments')->where('order_id', $order->getKey())->delete();
        DB::table('notifications')->delete();

        $order = Order::query()->findOrFail($order->getKey());
        $this->assertSame(0, $order->payments()->count());
        $this->assertSame(number_format($amount, 2, '.', ''), (string) $order->paid_amount);

        return $order;
    }

    private function plainOrder(): Order
    {
        $customer = Customer::query()->create(['name' => 'Plain', 'phone' => '01711111111']);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'paid_amount' => 0, 'shipping_fee' => 110, 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->product->getKey(), 'quantity' => 1, 'unit_price' => 540]);

        return $order->refresh();
    }

    private function paymentAlerts(): Collection
    {
        return $this->owner->fresh()->notifications()->get()
            ->filter(fn ($notification): bool => ($notification->data['alert_kind'] ?? null) === 'order.payment_received')
            ->values();
    }
}
