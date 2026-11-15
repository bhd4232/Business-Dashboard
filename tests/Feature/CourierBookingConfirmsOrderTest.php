<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusTransition;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Owner request 2026-11-13: booking a parcel at the courier makes the order Confirmed, and the courier saying
 * "in transit" makes it Processing, both by themselves. A booking only ever moves a Draft forward.
 */
class CourierBookingConfirmsOrderTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private CourierProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Auto Status Co', 'slug' => 'auto-status-co', 'invoice_prefix' => 'ASC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->customer = Customer::query()->create([
            'name' => 'Karim', 'phone' => '01711000111', 'address' => 'Mirpur, Dhaka', 'opening_balance' => 0, 'is_active' => true,
        ]);
        $this->provider = CourierProvider::query()->create([
            'company_id' => $this->company->id, 'name' => 'Own Rider', 'slug' => 'own-rider', 'driver' => CourierProvider::DRIVER_MANUAL,
            'credentials' => [], 'settings' => [], 'is_active' => true,
        ]);
    }

    /** An order with one product line; $stock units are in stock. */
    private function order(string $status = Order::STATUS_DRAFT, int $quantity = 1, int $stock = 5): Order
    {
        static $sku = 0;
        $sku++;

        $product = Product::query()->create([
            'name' => 'Auto Product '.$sku, 'sku' => 'AUTO-'.$sku, 'price' => 500, 'sale_price' => 500, 'cost_price' => 300,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);

        if ($stock > 0) {
            StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'purchase', 'quantity' => $stock]);
        }

        $order = Order::query()->create(['customer_id' => $this->customer->getKey(), 'customer_name' => 'Karim', 'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => $quantity, 'unit_price' => 500]);

        if ($status !== Order::STATUS_DRAFT) {
            $order->update(['status' => $status]);
        }

        return $order->refresh();
    }

    private function book(Order $order, array $data = ['tracking_id' => 'RIDER-1']): CourierBooking
    {
        return app(CourierService::class)->createManualBooking($order, ['courier_provider_id' => $this->provider->id] + $data);
    }

    public function test_booking_a_draft_order_confirms_it(): void
    {
        $order = $this->order();

        $booking = $this->book($order);

        $order->refresh();
        $this->assertSame(Order::STATUS_CONFIRMED, $order->status);
        $this->assertSame(CourierBooking::STATUS_BOOKED, $order->delivery_status);
        $this->assertSame(CourierBooking::STATUS_BOOKED, $booking->status);

        // The Activity shows who did it: the courier, not a person.
        $transition = OrderStatusTransition::query()->where('order_id', $order->id)->where('to_status', Order::STATUS_CONFIRMED)->latest('id')->first();
        $this->assertNotNull($transition);
        $this->assertSame('courier', $transition->source);
    }

    public function test_a_booking_without_parcel_details_yet_also_confirms_the_order(): void
    {
        $order = $this->order();

        $booking = $this->book($order, []);

        $this->assertSame(CourierBooking::STATUS_BOOKING_PENDING, $booking->status);
        $this->assertSame(Order::STATUS_CONFIRMED, $order->refresh()->status);
    }

    public function test_booking_never_takes_a_confirmed_or_processing_order_backwards(): void
    {
        $confirmed = $this->order(Order::STATUS_CONFIRMED);
        $this->book($confirmed);
        $this->assertSame(Order::STATUS_CONFIRMED, $confirmed->refresh()->status);

        $processing = $this->order(Order::STATUS_PROCESSING);
        $this->book($processing);
        $this->assertSame(Order::STATUS_PROCESSING, $processing->refresh()->status);
    }

    public function test_in_transit_makes_a_confirmed_order_processing(): void
    {
        $order = $this->order();
        $booking = $this->book($order);
        $this->assertSame(Order::STATUS_CONFIRMED, $order->refresh()->status);

        app(CourierService::class)->updateStatus($booking, CourierBooking::STATUS_IN_TRANSIT, 'Courier is on the way.');

        $order->refresh();
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertSame(CourierBooking::STATUS_IN_TRANSIT, $order->delivery_status);
    }

    public function test_a_draft_order_that_already_has_a_parcel_is_confirmed_then_processing_when_the_courier_reports_in_transit(): void
    {
        // A booking made before this rule existed: the order is still a Draft while the parcel is booked.
        $order = $this->order();
        $booking = CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $this->provider->id, 'order_id' => $order->id,
            'tracking_id' => 'OLD-1', 'status' => CourierBooking::STATUS_BOOKED, 'recipient_name' => 'Karim', 'cod_amount' => 500,
        ]);
        $order->forceFill(['delivery_status' => CourierBooking::STATUS_BOOKED])->saveQuietly();
        $this->assertSame(Order::STATUS_DRAFT, $order->refresh()->status);

        app(CourierService::class)->updateStatus($booking, CourierBooking::STATUS_IN_TRANSIT);

        $order->refresh();
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertSame(CourierBooking::STATUS_IN_TRANSIT, $order->delivery_status);
    }

    public function test_a_draft_order_with_not_enough_stock_is_not_booked_at_all(): void
    {
        $order = $this->order(quantity: 3, stock: 1);

        try {
            $this->book($order);
            $this->fail('The booking should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Not enough stock', collect($exception->errors())->flatten()->implode(' '));
        }

        $this->assertSame(0, CourierBooking::query()->where('order_id', $order->id)->count());
        $this->assertSame(Order::STATUS_DRAFT, $order->refresh()->status);
        $this->assertSame(CourierBooking::STATUS_NOT_BOOKED, $order->delivery_status);
    }

    public function test_a_cancelled_courier_booking_does_not_confirm_a_draft_order(): void
    {
        $order = $this->order();
        $booking = CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $this->provider->id, 'order_id' => $order->id,
            'tracking_id' => 'OLD-2', 'status' => CourierBooking::STATUS_BOOKING_PENDING, 'recipient_name' => 'Karim', 'cod_amount' => 500,
        ]);

        app(CourierService::class)->updateStatus($booking, CourierBooking::STATUS_CANCELLED);

        $this->assertSame(Order::STATUS_DRAFT, $order->refresh()->status);
    }
}
