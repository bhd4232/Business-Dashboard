<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\SmsTemplate;
use App\Models\StockMovement;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderStatusSmsService;
use App\Services\SmsTemplateService;
use App\Services\StorefrontOrderPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Money a website customer pays online (owner request 2026-12-16): the order carries it in its Payments History,
 * the staff get a "Payment received" alert, and the customer's SMS can say what is paid and what is still due.
 */
class OnlinePaymentNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Order $order;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['sms.example.test/*' => Http::response('OK', 200)]);
        Queue::fake();

        $this->company = Company::query()->create(['name' => 'Pay Co', 'slug' => 'pay-co', 'invoice_prefix' => 'PAY', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $setting = StorefrontSetting::query()->create([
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
        $product = Product::query()->create(['name' => 'Lipstick', 'sku' => 'LIP-1', 'price' => 540, 'sale_price' => 540, 'stock' => 0]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 5]);

        $payment = StorefrontPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'storefront_setting_id' => $setting->getKey(),
            'gateway' => 'zinipay',
            'purpose' => StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY,
            'amount' => 110,
            'status' => StorefrontPayment::STATUS_COMPLETED,
            'checkout_data' => [
                'name' => 'Buyer', 'phone' => '+8801700111222', 'email' => '', 'address' => 'Mirpur', 'delivery_area' => 'inside', 'shipping_fee' => 110,
                'items' => [['product_id' => $product->getKey(), 'product_variant_id' => null, 'variant_label' => null, 'quantity' => 1, 'unit_price' => 540, 'unit_cost' => 300]],
            ],
        ]);

        $this->order = app(StorefrontOrderPlacementService::class)->placePaidCheckout($payment);
    }

    public function test_the_online_advance_is_in_the_payments_history_and_the_due_is_the_rest(): void
    {
        $order = Order::query()->findOrFail($this->order->getKey());

        $this->assertSame(1, $order->payments()->count());
        $this->assertSame('110.00', (string) $order->payments()->value('amount'));
        $this->assertSame('650.00', (string) $order->total_amount);
        $this->assertSame('110.00', (string) $order->paid_amount);
        $this->assertSame('540.00', (string) $order->due_amount);

        // A later payment no longer wipes the advance.
        $order->recalculatePaidAmount();
        $this->assertSame('540.00', (string) $order->fresh()->due_amount);
    }

    public function test_the_staff_are_told_when_online_money_arrives_but_not_for_a_payment_they_type(): void
    {
        $alerts = $this->owner->notifications()->get()->filter(fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'order.payment_received');
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Tk 110 received', json_encode($alerts->first()->data));
        $this->assertStringContainsString('Still due: Tk 540', json_encode($alerts->first()->data));

        $this->actingAs($this->owner);
        OrderPayment::query()->create(['order_id' => $this->order->getKey(), 'type' => OrderPayment::TYPE_PARTIAL, 'method' => 'cash', 'amount' => 40]);

        $this->assertCount(1, $this->owner->fresh()->notifications()->get()->filter(fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'order.payment_received'));
    }

    public function test_the_customer_sms_can_show_the_paid_and_the_due_amount(): void
    {
        SmsTemplate::query()->create(['company_id' => $this->company->getKey(), 'key' => SmsTemplateService::ORDER_PLACED, 'body' => 'Total :total, paid :paid, due :due']);

        app(OrderStatusSmsService::class)->sendPlaced($this->order->getKey());

        $sent = Http::recorded()->map(fn (array $pair) => urldecode($pair[0]->url()))->filter(fn (string $url): bool => str_contains($url, 'sms.example.test'));
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Total 650, paid 110, due 540', $sent->first());
    }
}
