<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\EditOrder as EditOrderPage;
use App\Filament\Reseller\Pages\Orders;
use App\Jobs\CheckExternalCourierFraudJob;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderStatusWorkflowService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner rules (2026-11-08): the reseller changes their portal order -- any
 * delivery method, any product (add, remove, a new quantity), their price and
 * their customer's details -- until the courier is booked, even after the
 * store verified a payment. On an order paid in advance a higher total asks
 * only for the extra and a lower one credits the verified surplus to the
 * reseller's deposit.
 */
class ResellerOrderEditTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected StorefrontPaymentMethod $bkash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Parcel Co', 'slug' => 'parcel-co', 'domain' => 'parcel-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'PCL', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 10,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'instructions' => 'Send money', 'is_active' => true,
        ]);
        $this->reseller = $this->makeReseller('01711000001');
        Queue::fake();
    }

    public function test_a_store_delivered_order_is_changed_with_the_delivery_charge_commission_and_stock_worked_out_again(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $plain = $this->pickProduct('Plain', tier: null, stock: 20, price: 200);
        $order = $this->placeStoreOrder([
            ['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 500],
            ['product_id' => $plain->getKey(), 'quantity' => 1],
        ]);
        $this->confirm($order);
        $this->assertSame(2, $this->soldPieces($order, $ring));
        $ringLine = $order->items()->where('product_id', $ring->getKey())->sole();
        $this->assertSame(70.0, (float) $order->fresh()->shipping_fee);
        $this->assertSame(380.0, (float) ResellerCommission::query()->where('order_id', $order->getKey())->value('amount'));

        // Take Plain off, sell one Ring at 520 and move the parcel outside Dhaka.
        $updated = $this->edit($order, [['item_id' => $ringLine->getKey(), 'quantity' => 1, 'price' => 520]], buyer: [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Chattogram, Agrabad',
        ]);

        $this->assertSame([$ring->getKey()], $updated->items()->pluck('product_id')->all());
        $this->assertSame('outside', $updated->shipping_zone);
        $this->assertSame(110.0, (float) $updated->shipping_fee);
        $this->assertSame(630.0, (float) $updated->total_amount); // 520 + 110
        $this->assertSame(630.0, (float) $updated->due_amount);
        $this->assertSame(210.0, (float) ResellerCommission::query()->where('order_id', $order->getKey())->value('amount'));
        // The confirmed order's stock follows: one Ring left the shelf, Plain is back.
        $this->assertSame(1, $this->soldPieces($order, $ring));
        $this->assertSame(0, $this->soldPieces($order, $plain));
        $this->assertStringContainsString('Delivery address: Chattogram, Agrabad', $updated->note);
        $this->assertStringContainsString('Changed by the reseller on', $updated->note);
        $this->assertNull($updated->reseller_parcel_id);
        // No payment is asked for a cash-on-delivery order.
        $this->assertSame(0, $updated->resellerAdvancePayments()->count());
    }

    public function test_a_store_delivered_price_never_goes_below_the_base_price_and_a_product_without_a_wholesale_rate_uses_its_normal_price(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $plain = $this->pickProduct('Plain', tier: null, stock: 20, price: 200);
        $order = $this->placeStoreOrder([
            ['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500],
            ['product_id' => $plain->getKey(), 'quantity' => 1],
        ]);
        $ringLine = $order->items()->where('product_id', $ring->getKey())->sole();
        $plainLine = $order->items()->where('product_id', $plain->getKey())->sole();

        $this->assertSame(200.0, (float) $plainLine->reseller_base_price);

        $errors = $this->errorsFor(fn () => $this->edit($order, [
            ['item_id' => $ringLine->getKey(), 'quantity' => 1, 'price' => 300],
            ['item_id' => $plainLine->getKey(), 'quantity' => 1],
        ]));
        $this->assertSame(['data.items.0.price'], array_keys($errors));

        $errors = $this->errorsFor(fn () => $this->edit($order, [
            ['item_id' => $ringLine->getKey(), 'quantity' => 1, 'price' => 310],
            ['item_id' => $plainLine->getKey(), 'quantity' => 1, 'price' => 199],
        ]));
        $this->assertSame(['data.items.1.price'], array_keys($errors));

        $this->edit($order, [
            ['item_id' => $ringLine->getKey(), 'quantity' => 1, 'price' => 310],
            // The normal price is the floor; the reseller keeps the difference.
            ['item_id' => $plainLine->getKey(), 'quantity' => 3, 'price' => 260],
        ]);
        $this->assertSame(310.0, (float) $ringLine->fresh()->unit_price);
        $this->assertSame(260.0, (float) $plainLine->fresh()->unit_price);
        $this->assertSame(3, (int) $plainLine->fresh()->quantity);

        // The last product cannot be taken off.
        $this->assertArrayHasKey('data.items', $this->errorsFor(fn () => $this->edit($order, [])));
    }

    public function test_a_store_delivered_order_locks_once_the_courier_is_booked_or_the_order_is_closed(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $order = $this->placeStoreOrder([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $line = $order->items()->sole();
        $service = app(ResellerOwnCourierService::class);

        $this->assertTrue($service->canEdit($order->fresh()));
        // Confirmed and processing orders can still be changed: only the booking locks.
        $this->confirm($order);
        $this->assertTrue($service->canEdit($order->fresh()));

        $order->forceFill(['delivery_status' => CourierBooking::STATUS_BOOKED])->saveQuietly();
        $this->assertFalse($service->canEdit($order->fresh()));
        $this->assertArrayHasKey('data.items', $this->errorsFor(fn () => $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 500]])));
        $this->assertSame(1, (int) $line->fresh()->quantity);

        foreach ([Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_COMPLETED] as $status) {
            $order->forceFill(['delivery_status' => CourierBooking::STATUS_NOT_BOOKED, 'status' => $status])->saveQuietly();
            $this->assertFalse($service->canEdit($order->fresh()), $status);
        }

        // An ERP order that staff gave to the reseller is not a portal order.
        $order->forceFill(['status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN])->saveQuietly();
        $this->assertFalse($service->canEdit($order->fresh()));

        // A failed or cancelled booking leaves the order open again.
        $order->forceFill(['source' => Order::SOURCE_RESELLER_PORTAL, 'delivery_status' => CourierBooking::STATUS_FAILED])->saveQuietly();
        $this->assertTrue($service->canEdit($order->fresh()));
    }

    public function test_a_new_phone_gets_the_courier_fraud_look_up_again_on_a_cash_on_delivery_order(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $order = $this->placeStoreOrder([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $line = $order->items()->sole();
        Queue::assertPushed(CheckExternalCourierFraudJob::class, 1);

        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 500]]);
        Queue::assertPushed(CheckExternalCourierFraudJob::class, 1);

        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 500]], buyer: [
            'name' => 'Other', 'phone' => '01733000001', 'address' => 'Dhaka, Mirpur',
        ]);
        Queue::assertPushed(CheckExternalCourierFraudJob::class, 2);
    }

    public function test_a_zero_condition_order_asks_only_for_the_extra_and_credits_a_lower_total_to_the_deposit(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 900]]);
        $line = $order->items()->sole();
        $this->assertSame(690.0, (float) $order->total_amount); // 2 x 310 + 70
        $service->verifyPayment($order->resellerAdvancePayment);
        $this->assertSame('verified', $service->paymentState($order->fresh()->load('resellerAdvancePayments')));

        // Three pieces: only the extra 310 is asked for, and the order is not verified until it is.
        $this->assertArrayHasKey('data.payment_method_id', $this->errorsFor(fn () => $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 3, 'price' => 900]])));
        $quote = app(ResellerOrderPlacementService::class)->quoteEdit($this->reseller, $order->fresh(), [['item_id' => $line->getKey(), 'quantity' => 3, 'price' => 900]]);
        $this->assertSame(1000.0, $quote['total']);
        $this->assertSame(310.0, $quote['extra']);
        $this->assertSame(0.0, $quote['credit_now']);

        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 3, 'price' => 900]], payment: $this->payment('TRX-EXTRA'));
        $order = $order->fresh()->load('resellerAdvancePayments');
        $this->assertSame([690.0, 310.0], $order->resellerAdvancePayments->map(fn ($payment): float => (float) $payment->amount)->all());
        $this->assertSame('waiting', $service->paymentState($order));
        $this->assertNotNull($order->courierBookingBlocker());
        $service->verifyPayment($order->resellerAdvancePayments->last());
        $this->assertSame('verified', $service->paymentState($order->fresh()->load('resellerAdvancePayments')));

        // Back to one piece: 690 of the 1000 verified goes to the deposit (it cannot be withdrawn, only used on orders).
        $quote = app(ResellerOrderPlacementService::class)->quoteEdit($this->reseller, $order->fresh(), [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]]);
        $this->assertSame(380.0, $quote['total']);
        $this->assertSame(620.0, $quote['credit_now']);
        $this->assertSame(0.0, $quote['to_send']);

        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]]);

        $order = $order->fresh()->load('resellerAdvancePayments');
        $this->assertSame(380.0, (float) $order->total_amount);
        $this->assertSame(620.0, $service->depositBalance($this->reseller));
        $this->assertSame(620.0, $service->creditedFrom($order));
        $this->assertSame('verified', $service->paymentState($order));
        $this->assertSame(0.0, $service->outstandingAmount($order));
        $this->assertNull($order->courierBookingBlocker());
        // The same edit again credits nothing twice.
        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]]);
        $this->assertSame(620.0, $service->depositBalance($this->reseller));

        // Raising it again is paid from that deposit first, so the reseller sends nothing.
        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 900]]);
        $order = $order->fresh()->load('resellerAdvancePayments');
        $this->assertSame(690.0, (float) $order->total_amount);
        $this->assertSame(310.0, $service->depositBalance($this->reseller));
        $this->assertSame('verified', $service->paymentState($order));
        $this->assertSame(0.0, $service->outstandingAmount($order));
    }

    public function test_a_lower_total_waits_for_the_verification_before_it_credits_the_deposit(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 900]]);
        $line = $order->items()->sole();

        // Nothing is verified yet: nothing is credited, and no new payment is asked for.
        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]]);
        $this->assertSame(0.0, $service->depositBalance($this->reseller));
        $this->assertSame(1, $order->resellerAdvancePayments()->count());

        // The store verifies what was sent (690 for a 380 order): the surplus is credited then.
        $service->verifyPayment($order->fresh()->resellerAdvancePayment);
        $this->assertSame(310.0, $service->depositBalance($this->reseller));
        $this->assertSame('verified', $service->paymentState($order->fresh()->load('resellerAdvancePayments')));
    }

    public function test_an_own_courier_order_can_be_lowered_after_verification_and_the_surplus_returns_to_the_deposit(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $plain = $this->pickProduct('Plain', tier: null, stock: 20, price: 200);
        $service = app(ResellerOwnCourierService::class);
        $order = app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], [
            ['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 650],
            ['product_id' => $plain->getKey(), 'quantity' => 1, 'price' => 260],
        ], ['courier_name' => 'Pathao', 'parcel_id' => 'PATHAO-1'] + $this->payment('TRX1'));
        $this->assertSame(820.0, (float) $order->total_amount);
        $service->verifyPayment($order->resellerAdvancePayment);
        $ringLine = $order->items()->where('product_id', $ring->getKey())->sole();

        // Plain comes off and the parcel ID is corrected; 200 goes back to the deposit.
        $updated = $this->edit($order, [['item_id' => $ringLine->getKey(), 'quantity' => 2, 'price' => 650]], courier: ['courier_name' => 'RedX', 'parcel_id' => 'REDX-2']);

        $this->assertSame(620.0, (float) $updated->total_amount);
        $this->assertSame('REDX-2', $updated->reseller_parcel_id);
        $this->assertStringContainsString("Reseller's courier: RedX, parcel ID: REDX-2", $updated->note);
        $this->assertSame(200.0, $service->depositBalance($this->reseller));
        $this->assertSame('verified', $service->paymentState($updated->load('resellerAdvancePayments')));
        $this->assertSame(0.0, (float) $updated->due_amount);
        $this->assertSame(1, $updated->resellerAdvancePayments()->count());
    }

    public function test_cancelling_after_a_lower_total_never_returns_the_same_deposit_money_twice(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        // The deposit alone pays the whole order: 2 x 310 + 70 = 690.
        $this->creditDeposit(690);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 900]], []);
        $line = $order->items()->sole();
        $this->assertSame(0.0, $service->depositBalance($this->reseller));

        // One piece: 310 returns to the deposit as a credit; the order now holds 380 of the deposit's money.
        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]]);
        $this->assertSame(310.0, $service->depositBalance($this->reseller));

        // Cancelling gives back the 380 the order still holds, not the 690 it first took.
        $this->asStaff();
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CANCELLED, 'Changed mind');
        $this->assertSame(690.0, $service->depositBalance($this->reseller));
    }

    public function test_a_store_delivered_order_changes_to_an_own_courier_order_paid_in_advance(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $order = $this->placeStoreOrder([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 450]]);
        $line = $order->items()->sole();
        $this->assertSame(450.0, (float) $line->unit_price);
        $this->assertNotNull($order->resellerCommission);

        $lines = [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 450]];
        // Paid in advance needs the parcel ID and the payment.
        $errors = $this->errorsFor(fn () => $this->edit($order, $lines, method: 'own'));
        $this->assertArrayHasKey('data.parcel_id', $errors);

        $this->edit($order, $lines, courier: ['courier_name' => 'Pathao', 'parcel_id' => 'PT-1'], payment: $this->payment('TRX-OWN'), method: 'own');

        $order = $order->fresh()->load('resellerAdvancePayments');
        $line = $line->fresh();
        $this->assertTrue((bool) $order->reseller_own_courier);
        $this->assertFalse((bool) $order->reseller_zero_condition);
        $this->assertSame('PT-1', $order->reseller_parcel_id);
        // The reseller now pays the store price; 450 stays as their customer's price; there is no commission.
        $this->assertSame(310.0, (float) $line->unit_price);
        $this->assertNull($line->reseller_base_price);
        $this->assertSame(450.0, (float) $line->reseller_retail_price);
        $this->assertNull($order->resellerCommission()->first());
        $this->assertSame(1, $order->resellerAdvancePayments->count());
        $this->assertSame((float) $order->total_amount, (float) $order->resellerAdvancePayments->first()->amount);

        // Own courier -> zero condition: the money already sent stays; only the delivery side changes.
        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 450]], method: 'zero', payment: $this->payment('TRX-ZERO'));
        $order = $order->fresh();
        $this->assertFalse((bool) $order->reseller_own_courier);
        $this->assertTrue((bool) $order->reseller_zero_condition);
        $this->assertNull($order->reseller_parcel_id);
    }

    public function test_a_zero_condition_order_goes_back_to_store_delivery_while_no_money_reached_the_store(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 900]]);
        $line = $order->items()->sole();
        $this->assertNull($order->resellerCommission()->first());

        $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 900]], method: 'store');

        $order = $order->fresh()->load('resellerAdvancePayments');
        $line = $line->fresh();
        $this->assertFalse($order->isResellerPrepaid());
        // The customer's price is the selling price again, over the base price; the commission is back.
        $this->assertSame(900.0, (float) $line->unit_price);
        $this->assertSame(310.0, (float) $line->reseller_base_price);
        $this->assertNull($line->reseller_retail_price);
        $this->assertSame(1180.0, (float) $order->resellerCommission()->first()->amount);
        // The payment that was only waiting is closed; nothing is owed on a cash-on-delivery order.
        $this->assertSame([\App\Models\StorefrontPayment::STATUS_FAILED], $order->resellerAdvancePayments->pluck('status')->all());
        $this->assertSame(0.0, $service->verifiedAmount($order));
    }

    public function test_an_order_whose_payment_reached_the_store_cannot_go_back_to_store_delivery(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 900]]);
        $service->verifyPayment($order->resellerAdvancePayment);
        $line = $order->items()->sole();

        $errors = $this->errorsFor(fn () => $this->edit($order, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 900]], method: 'store'));

        $this->assertSame(['data.delivery_method'], array_keys($errors));
        $this->assertTrue($order->fresh()->reseller_zero_condition);
    }

    public function test_the_edit_page_offers_the_delivery_method_and_saves_a_change(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $order = $this->placeStoreOrder([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $this->asPortal();

        $page = Livewire::test(EditOrderPage::class, ['record' => $order->getKey()])
            ->assertFormSet(['delivery_method' => 'store'])
            ->assertSee('My own courier')
            ->fillForm(['delivery_method' => 'own', 'courier_name' => 'Pathao', 'parcel_id' => 'PT-77',
                'payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'TRX-PAGE'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue((bool) $order->fresh()->reseller_own_courier);
        $this->assertSame('PT-77', $order->fresh()->reseller_parcel_id);
    }

    public function test_the_portal_edit_page_changes_a_store_delivered_order(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $plain = $this->pickProduct('Plain', tier: null, stock: 20, price: 200);
        $order = $this->placeStoreOrder([
            ['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500],
            ['product_id' => $plain->getKey(), 'quantity' => 1],
        ]);
        $other = $this->makeReseller('01711000002');
        $this->asPortal();

        Livewire::test(Orders::class)
            ->assertTableActionVisible('edit', $order)
            ->assertTableActionHasUrl('edit', EditOrderPage::getUrl(['record' => $order->getKey()]), $order);

        $this->get('https://reseller.parcel-co.example.test/portal/orders/'.$order->getKey().'/edit')
            ->assertOk()
            ->assertSee('Change order '.$order->order_number)
            ->assertSee('until the store books the courier');

        $page = Livewire::test(EditOrderPage::class, ['record' => $order->getKey()])
            ->assertFormSet(['name' => 'Buyer', 'address' => 'Dhaka, Mirpur'])
            ->assertFormFieldIsHidden('parcel_id')
            ->assertFormFieldIsHidden('transaction_id');
        // Take the second product off and raise the first one's quantity.
        $items = $page->get('data.items');
        $keys = array_keys($items);
        $items[$keys[0]]['quantity'] = 3;
        unset($items[$keys[1]]);
        $page->set('data.items', $items)
            ->assertSee('Customer pays on delivery')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(Orders::getUrl());

        $order->refresh();
        $this->assertSame([$ring->getKey()], $order->items()->pluck('product_id')->all());
        $this->assertSame(3, (int) $order->items()->sole()->quantity);
        $this->assertSame(1570.0, (float) $order->total_amount); // 3 x 500 + 70

        // Another reseller cannot open it.
        $this->actingAs($other, 'customer');
        Livewire::test(EditOrderPage::class, ['record' => $order->getKey()])->assertNotFound();
    }

    public function test_the_edit_page_does_not_open_for_a_booked_order(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $order = $this->placeStoreOrder([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $order->forceFill(['delivery_status' => CourierBooking::STATUS_BOOKED])->saveQuietly();
        $this->asPortal();

        Livewire::test(Orders::class)->assertTableActionHidden('edit', $order);
        Livewire::test(EditOrderPage::class, ['record' => $order->getKey()])->assertRedirect(Orders::getUrl());
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    protected function placeStoreOrder(array $lines): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], $lines);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>|null  $payment
     */
    protected function placeZero(array $lines, ?array $payment = null): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], $lines, null, $payment ?? $this->payment('TRX1'));
    }

    /** @return array<string, mixed> */
    protected function payment(string $transactionId): array
    {
        return ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => $transactionId];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>|null  $buyer
     * @param  array<string, mixed>  $courier
     * @param  array<string, mixed>  $payment
     */
    protected function edit(Order $order, array $lines, ?array $buyer = null, array $courier = [], array $payment = [], ?string $method = null): Order
    {
        return app(ResellerOrderPlacementService::class)->updateOrder(
            $this->reseller,
            $order,
            $buyer ?? ['name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur'],
            $lines,
            $courier,
            $payment,
            $method,
        );
    }

    protected function confirm(Order $order): void
    {
        $this->asStaff();
        app(OrderStatusWorkflowService::class)->transition($order->fresh(), Order::STAGE_CONFIRMED, null, 'test');
    }

    protected function soldPieces(Order $order, Product $product): int
    {
        return (int) abs(StockMovement::query()
            ->where('type', 'sale')
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->getKey())
            ->where('product_id', $product->getKey())
            ->sum('quantity'));
    }

    /** @return array<string, array<int, string>> */
    protected function errorsFor(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('Expected a validation error.');
    }

    protected function asPortal(): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    protected function asStaff(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    protected function creditDeposit(float $amount): void
    {
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(),
            'type' => ResellerDepositEntry::TYPE_ADJUSTMENT, 'amount' => $amount, 'note' => 'Top up',
        ]);
    }

    protected function makeReseller(string $phone): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$phone, 'phone' => $phone, 'reseller_status' => 'approved',
            'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop', 'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }

    protected function pickProduct(string $name, ?float $tier, int $stock, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'OC-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0,
            'tier_prices' => $tier === null ? [] : [['min_qty' => 1, 'price' => $tier]],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => $stock]);
        ResellerProduct::query()->create([
            'customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true,
        ]);

        return $product->fresh();
    }
}
