<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\Support\CustomerViewData;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StorefrontPayment;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CustomerCreditService;
use App\Services\StorefrontPaymentService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-12-17: "someone orders ৳54,000 and pays ৳1,00,000 — the ৳46,000 left must stay as their credit",
 * and a website customer's manual payment (Send Money, merchant QR, bank) is verified by a person, who says what
 * arrived and in which account; it then goes into the order's Payments History.
 */
class CustomerCreditTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $product;

    private Account $bkash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$this->company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->customer = Customer::query()->create(['name' => 'Big Buyer', 'phone' => '01722223333', 'address' => 'Dhaka', 'opening_balance' => 0, 'is_active' => true]);
        $this->product = Product::query()->create(['name' => 'Solar panel', 'sku' => 'SOL-1', 'price' => 1000, 'sale_price' => 1000, 'cost_price' => 700, 'stock' => 0, 'is_active' => true]);
        StockMovement::query()->create(['product_id' => $this->product->getKey(), 'type' => 'purchase', 'quantity' => 500]);
        $this->bkash = Account::query()->create(['name' => 'bKash Merchant', 'type' => 'mobile_banking', 'opening_balance' => 0]);
    }

    public function test_money_paid_above_the_total_stays_with_the_customer_as_credit(): void
    {
        $order = $this->order(54);
        $this->pay($order, 100000);
        $order->refresh();

        $this->assertSame('100000.00', (string) $order->paid_amount);
        $this->assertSame('0.00', (string) $order->due_amount);
        $this->assertEqualsWithDelta(0.0, $order->courierCodAmount(), 0.001);
        $this->assertSame(46000.0, $this->credit());
        $this->assertSame('-46000.00', (string) $this->customer->fresh()->current_balance, 'The customer is owed, not owing.');

        $view = CustomerViewData::for($this->customer->fresh());
        $this->assertSame(46000.0, $view['creditRaw']);

        $this->get(route('orders.print', ['order' => $order]))->assertOk()->assertSee('Kept as customer credit');
    }

    public function test_the_credit_follows_the_payments_and_the_order_total(): void
    {
        $order = $this->order(54);
        $payment = $this->pay($order, 100000);

        $payment->update(['amount' => 60000]);
        $this->assertSame(6000.0, $this->credit());

        // A bigger order uses up the extra.
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->product->getKey(), 'quantity' => 4, 'unit_price' => 1000]);
        $this->assertSame(2000.0, $this->credit());

        // A payment moved to Trash takes its credit with it, and brings it back on restore.
        $payment->delete();
        $this->assertSame(0.0, $this->credit());
        $this->assertSame('58000.00', (string) $order->fresh()->due_amount);
        $payment->restore();
        $this->assertSame(2000.0, $this->credit());
    }

    public function test_the_credit_pays_another_order_only_when_staff_use_it(): void
    {
        $this->pay($this->order(54), 100000);
        $next = $this->order(20);

        $this->assertSame('20000.00', (string) $next->fresh()->due_amount, 'Never used by itself.');
        $this->assertSame(20000.0, app(CustomerCreditService::class)->usableOn($next));

        Livewire::test(ViewOrder::class, ['record' => $next->getKey()])
            ->callAction('payFromCustomerCredit', data: ['amount' => 20000])
            ->assertHasNoActionErrors();

        $next->refresh();
        $row = $next->payments()->sole();
        $this->assertSame(OrderPayment::METHOD_CUSTOMER_CREDIT, $row->method);
        $this->assertNull($row->account_id, 'No money account: this money came in with the first order.');
        $this->assertSame(0, TransactionLedger::query()->where('reference_type', OrderPayment::class)->where('reference_id', $row->getKey())->count());
        $this->assertSame('0.00', (string) $next->due_amount);
        $this->assertSame(26000.0, $this->credit());
        $this->assertSame('-26000.00', (string) $this->customer->fresh()->current_balance);

        // Removing the credit payment gives the credit back.
        $row->delete();
        $this->assertSame(46000.0, $this->credit());
        $this->assertSame('20000.00', (string) $next->fresh()->due_amount);
    }

    public function test_the_credit_never_pays_more_than_it_holds_or_than_is_due(): void
    {
        $this->pay($this->order(54), 60000);
        $next = $this->order(20);

        $this->assertSame(6000.0, app(CustomerCreditService::class)->usableOn($next));
        $this->expectException(ValidationException::class);
        app(CustomerCreditService::class)->useOnOrder($next, 6000.01);
    }

    public function test_a_resellers_order_keeps_its_extra_in_the_resellers_own_deposit(): void
    {
        $reseller = Customer::query()->create(['name' => 'Reseller', 'phone' => '01799990000', 'customer_type' => 'reseller', 'opening_balance' => 0, 'is_active' => true]);
        $order = $this->order(5);
        $order->forceFill(['reseller_customer_id' => $reseller->getKey()])->saveQuietly();
        $this->pay($order->fresh(), 8000);

        $this->assertSame(0.0, $this->credit());
    }

    public function test_staff_verify_a_manual_website_payment_with_the_amount_and_the_account(): void
    {
        $order = $this->order(54);
        $payment = $this->manualPayment($order, 54000);

        Livewire::test(ListStorefrontPayments::class)
            ->callAction(TestAction::make('verify')->table($payment), data: ['amount_received' => 100000, 'account_id' => $this->bkash->getKey()])
            ->assertHasNoActionErrors();

        $this->assertSame(StorefrontPayment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame('100000.00', (string) $payment->fresh()->amount);
        $row = $order->payments()->sole();
        $this->assertSame($this->bkash->getKey(), $row->account_id);
        $this->assertStringContainsString('[payment #'.$payment->getKey().']', $row->note);
        $this->assertSame('100000.00', (string) $this->bkash->fresh()->current_balance, 'The merchant account got the money.');
        $this->assertSame('0.00', (string) $order->fresh()->due_amount);
        $this->assertSame(46000.0, $this->credit());

        // Verified once only.
        $this->expectException(ValidationException::class);
        app(StorefrontPaymentService::class)->verifyManual($payment->fresh(), 100000, $this->bkash->getKey());
    }

    public function test_a_manual_payment_verified_before_the_fix_is_listed_never_added(): void
    {
        $order = $this->order(54);
        $payment = $this->manualPayment($order, 54000);
        $payment->update(['status' => StorefrontPayment::STATUS_COMPLETED]);

        $this->artisan('orders:record-online-payments --apply')
            ->expectsOutputToContain('to check by hand 1')
            ->assertSuccessful();
        $this->assertSame(0, $order->payments()->count());
    }

    private function order(int $thousands): Order
    {
        $order = Order::query()->create(['customer_id' => $this->customer->getKey(), 'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->product->getKey(), 'quantity' => $thousands, 'unit_price' => 1000]);
        $order->update(['status' => Order::STATUS_CONFIRMED]);

        return $order->refresh();
    }

    private function pay(Order $order, float $amount): OrderPayment
    {
        return OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_ADVANCE, 'account_id' => $this->bkash->getKey(), 'amount' => $amount]);
    }

    private function manualPayment(Order $order, float $amount): StorefrontPayment
    {
        return StorefrontPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'order_id' => $order->getKey(),
            'gateway' => 'manual',
            'amount' => $amount,
            'status' => StorefrontPayment::STATUS_PENDING,
            'payment_method' => '01711112222',
            'transaction_id' => 'BK123',
        ]);
    }

    private function credit(): float
    {
        return app(CustomerCreditService::class)->balance($this->customer);
    }
}
