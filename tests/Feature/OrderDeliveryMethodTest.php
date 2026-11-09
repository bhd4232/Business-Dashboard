<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\Support\OrderListData;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use App\Services\OrderDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-06: an order can be delivered by courier (as always), by an instant rider (Pathao Parcel,
 * Lalamove, Uber Parcel) or collected from the office. The last two need no courier provider, booking, shipping fee
 * or COD; they are Completed once handed over and paid in full. Every older order is a courier order.
 */
class OrderDeliveryMethodTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Rider Co', 'slug' => 'rider-co', 'invoice_prefix' => 'RDR', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->id]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->customer = Customer::query()->create(['name' => 'Rider Buyer', 'phone' => '01755555555', 'address' => 'Dhanmondi, Dhaka', 'opening_balance' => 0, 'is_active' => true]);
        $this->product = Product::query()->create([
            'name' => 'Rider Earbuds', 'sku' => 'RDR-001', 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 0, 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
        $this->product->setStockFromProductForm(20);
    }

    /** A confirmed order of two ৳500 earbuds (৳1,000). */
    private function makeOrder(array $attributes = []): Order
    {
        $order = Order::query()->create([
            'customer_id' => $this->customer->id,
            'status' => Order::STATUS_DRAFT,
            'source' => Order::SOURCE_ADMIN,
            ...$attributes,
        ]);
        OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 500]);
        $order->forceFill(['status' => Order::STATUS_CONFIRMED])->save();

        return $order->refresh();
    }

    private function defaultCourier(): CourierProvider
    {
        return CourierProvider::query()->create([
            'company_id' => app(CompanyContext::class)->id(),
            'name' => 'Default Courier', 'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true, 'is_default' => true,
        ]);
    }

    public function test_an_order_is_a_courier_order_unless_another_method_is_chosen(): void
    {
        $courier = $this->defaultCourier();
        $order = $this->makeOrder();

        $this->assertSame(Order::DELIVERY_COURIER, $order->delivery_method);
        $this->assertTrue($order->usesCourier());
        $this->assertSame($courier->id, $order->courier_provider_id);
        $this->assertNull($order->courierBookingBlocker());
    }

    public function test_an_instant_or_pickup_order_gets_no_courier_no_shipping_fee_and_no_cod(): void
    {
        $this->defaultCourier();

        foreach ([Order::DELIVERY_INSTANT, Order::DELIVERY_PICKUP] as $method) {
            $order = $this->makeOrder(['delivery_method' => $method, 'shipping_fee' => 60, 'shipping_zone' => 'inside_dhaka']);

            $this->assertNull($order->courier_provider_id, $method);
            $this->assertEquals(0, $order->shipping_fee, $method);
            $this->assertEquals(1000, $order->total_amount, $method);
            $this->assertSame(0.0, $order->courierCodAmount(), $method);
            $this->assertNotNull($order->courierBookingBlocker(), $method);

            try {
                app(CourierService::class)->createManualBooking($order);
                $this->fail('A courier booking was made for a '.$method.' order.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('order', $exception->errors());
            }
        }
    }

    public function test_the_instant_service_is_kept_only_for_an_instant_order_and_the_method_must_be_known(): void
    {
        $instant = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'pathao_parcel']);
        $this->assertSame('Instant delivery · Pathao Parcel', $instant->deliveryMethodLabel());

        $pickup = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP, 'instant_service' => 'lalamove']);
        $this->assertNull($pickup->instant_service);
        $this->assertSame('Office pickup', $pickup->deliveryMethodLabel());

        $this->expectException(ValidationException::class);
        $this->makeOrder(['delivery_method' => 'drone']);
    }

    public function test_the_time_the_record_was_really_entered_is_logged_whatever_the_sale_date(): void
    {
        $order = $this->makeOrder(['order_date' => now()->subYear()->toDateString()]);

        $this->assertTrue($order->order_date->isSameDay(now()->subYear()));
        $this->assertNotNull($order->entered_at);
        $this->assertTrue($order->entered_at->isToday());

        // Not something a form or an import can set.
        $forged = Order::query()->create(['customer_id' => $this->customer->id, 'entered_at' => now()->subYears(3)]);
        $this->assertTrue($forged->entered_at->isToday());
    }

    public function test_handed_over_then_paid_completes_the_order(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'lalamove']);
        $service = app(OrderDeliveryService::class);

        $order = $service->markHandedOver($order, 'Rahim 01711112222');
        $this->assertSame(CourierBooking::STATUS_DELIVERED, $order->delivery_status);
        $this->assertSame('Rahim 01711112222', $order->delivery_reference);
        $this->assertNotNull($order->handed_over_at);
        $this->assertSame(Order::STATUS_CONFIRMED, $order->status, 'Still unpaid, so not completed.');
        $this->assertSame('Delivered', $order->deliveryStatusLabel());

        $service->recordPayment($order, 400);
        $order->refresh();
        $this->assertSame(Order::STATUS_CONFIRMED, $order->status);
        $this->assertEquals(600, $order->due_amount);

        $service->recordPayment($order, 600);
        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertEquals(0, $order->due_amount);
        $this->assertSame(['partial', 'final'], $order->payments()->orderBy('id')->pluck('type')->all());
    }

    public function test_paid_in_advance_then_handed_over_completes_the_order(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP, 'paid_amount' => 1000]);
        $this->assertEquals(0, $order->due_amount);
        $this->assertSame(Order::STATUS_CONFIRMED, $order->status, 'Paid, but the goods have not left.');

        $order = app(OrderDeliveryService::class)->markHandedOver($order, 'Mr Karim');

        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('Handed over', $order->deliveryStatusLabel());
    }

    public function test_a_payment_added_in_payments_history_also_completes_a_handed_over_order(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);
        app(OrderDeliveryService::class)->markHandedOver($order);

        $order->payments()->create(['amount' => 1000]);

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
    }

    public function test_a_courier_order_is_not_completed_by_payments_alone(): void
    {
        $order = $this->makeOrder(['delivery_status' => CourierBooking::STATUS_DELIVERED]);
        $order->payments()->create(['amount' => 1000]);

        $this->assertSame(Order::STATUS_CONFIRMED, $order->refresh()->status);
    }

    public function test_more_than_the_due_amount_is_refused_and_a_courier_order_is_left_alone(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);

        try {
            app(OrderDeliveryService::class)->recordPayment($order, 1500);
            $this->fail('An overpayment was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertSame(0, $order->payments()->count());

        $this->expectException(ValidationException::class);
        app(OrderDeliveryService::class)->markHandedOver($this->makeOrder());
    }

    public function test_the_fee_the_shop_paid_is_an_order_cost_and_comes_off_the_order_value(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'uber_parcel']);
        $this->assertEquals(0, $order->shopPaidDeliveryFee());

        app(OrderDeliveryService::class)->recordShopPaidFee($order, 120, 'Paid the rider up front');

        $this->assertEquals(120, $order->shopPaidDeliveryFee());
        $this->assertEquals(880, $order->netAfterShopPaidFee());
        $this->assertEquals(1000, $order->refresh()->total_amount, 'What the customer owes does not change.');
        $this->assertSame(OrderCost::HEAD_INSTANT_DELIVERY, $order->costs()->sole()->cost_head);

        $this->expectException(ValidationException::class);
        app(OrderDeliveryService::class)->recordShopPaidFee($this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]), 50);
    }

    public function test_the_method_is_locked_once_a_courier_is_booked_or_the_order_is_handed_over(): void
    {
        $this->defaultCourier();
        $order = $this->makeOrder();
        $this->assertTrue($order->canChangeDeliveryMethod());

        app(CourierService::class)->createManualBooking($order);
        $order->refresh();
        $this->assertFalse($order->canChangeDeliveryMethod());

        $order->delivery_method = Order::DELIVERY_PICKUP;
        $this->expectException(ValidationException::class);
        $order->save();
    }

    public function test_a_handed_over_order_cannot_change_its_method(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);
        app(OrderDeliveryService::class)->markHandedOver($order);

        $this->assertFalse($order->refresh()->canChangeDeliveryMethod());
    }

    public function test_the_order_page_of_an_instant_order_has_a_delivery_card_instead_of_the_courier_card(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'pathao_parcel']);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertSeeHtml('data-delivery-card')
            ->assertSee('Instant delivery · Pathao Parcel')
            ->assertSee('Waiting to hand over')
            ->assertSeeHtml("mountAction('markHandedOver')")
            ->assertSeeHtml("mountAction('completePayment')")
            ->assertDontSeeHtml("mountAction('bookCourier')")
            ->assertDontSee('Courier Status');
    }

    public function test_a_courier_order_page_is_unchanged(): void
    {
        $order = $this->makeOrder();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertDontSeeHtml('data-delivery-card')
            ->assertSeeHtml("mountAction('bookCourier')")
            ->assertDontSeeHtml("mountAction('markHandedOver')")
            ->assertDontSeeHtml("mountAction('completePayment')")
            ->assertSee('Courier Status');
    }

    public function test_the_order_page_buttons_hand_over_and_complete_the_payment(): void
    {
        $order = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('completePayment', ['amount' => 300])
            ->assertHasNoActionErrors();
        $this->assertEquals(700, $order->refresh()->due_amount);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('markHandedOver', ['delivery_reference' => 'Mr Karim', 'handed_over_at' => now()->toDateTimeString()])
            ->assertHasNoActionErrors();
        $this->assertSame(Order::STATUS_CONFIRMED, $order->refresh()->status);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('completePayment', ['amount' => 700])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertEquals(0, $order->due_amount);
    }

    public function test_the_rider_fee_button_is_only_for_an_instant_order(): void
    {
        $instant = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'lalamove']);
        $pickup = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);

        Livewire::test(ViewOrder::class, ['record' => $instant->getKey()])
            ->assertActionVisible('recordDeliveryFee')
            ->callAction('recordDeliveryFee', ['amount' => 90])
            ->assertHasNoActionErrors();
        $this->assertEquals(90, $instant->refresh()->shopPaidDeliveryFee());

        Livewire::test(ViewOrder::class, ['record' => $pickup->getKey()])->assertActionHidden('recordDeliveryFee');
    }

    public function test_the_new_order_form_saves_an_instant_order_without_a_courier_or_shipping_fee(): void
    {
        $this->defaultCourier();

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $this->customer->id,
                'order_date' => now()->subDays(40)->toDateString(),
                'status' => Order::STATUS_CONFIRMED,
                'delivery_method' => Order::DELIVERY_INSTANT,
                'instant_service' => 'pathao_parcel',
                'delivery_reference' => 'Rider Salam',
                'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 500]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::query()->sole();
        $this->assertSame(Order::DELIVERY_INSTANT, $order->delivery_method);
        $this->assertSame('pathao_parcel', $order->instant_service);
        $this->assertSame('Rider Salam', $order->delivery_reference);
        $this->assertNull($order->courier_provider_id);
        $this->assertEquals(0, $order->shipping_fee);
        $this->assertEquals(500, $order->total_amount);
        $this->assertTrue($order->order_date->isSameDay(now()->subDays(40)), 'The Sale Date stays what was typed.');
        $this->assertTrue($order->entered_at->isToday(), 'The entry log is today.');
    }

    public function test_the_instant_service_is_required_for_an_instant_order(): void
    {
        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $this->customer->id,
                'status' => Order::STATUS_CONFIRMED,
                'delivery_method' => Order::DELIVERY_INSTANT,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 500]],
            ])
            ->call('create')
            ->assertHasFormErrors(['instant_service' => 'required']);
    }

    public function test_the_orders_list_filters_by_method_and_waiting_for_a_courier_ignores_instant_orders(): void
    {
        $courier = $this->makeOrder();
        $instant = $this->makeOrder(['delivery_method' => Order::DELIVERY_INSTANT, 'instant_service' => 'lalamove']);
        $pickup = $this->makeOrder(['delivery_method' => Order::DELIVERY_PICKUP]);

        $this->assertSame(1, OrderListData::notBookedCount());

        Livewire::test(ListOrders::class)
            ->filterTable('delivery_method', Order::DELIVERY_PICKUP)
            ->assertCanSeeTableRecords([$pickup])
            ->assertCanNotSeeTableRecords([$courier, $instant])
            ->filterTable('delivery_method', Order::DELIVERY_INSTANT)
            ->assertCanSeeTableRecords([$instant])
            ->assertCanNotSeeTableRecords([$courier, $pickup]);
    }
}
