<?php

namespace Tests\Feature;

use App\Filament\Pages\ScanReturns;
use App\Jobs\ProcessCourierWebhook;
use App\Models\Category;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierWebhookLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierService;
use App\Services\OrderStatusWorkflowService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-21: the last step of a return is a scan (invoice barcode / QR, invoice number or the
 * courier's tracking code), staff count the pieces, and a courier's returned / cancelled webhook is counted: a
 * returning parcel becomes an expected return, a courier-cancelled order is cancelled.
 */
class ScanReturnsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $cap;

    private CourierProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Scan Return Co', 'slug' => 'scan-return-co', 'domain' => 'scan-return.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'SRC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))->withSession(['current_company_id' => $this->company->getKey()]);

        $category = Category::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Things', 'slug' => 'things', 'is_active' => true]);
        $this->cap = Product::query()->create([
            'company_id' => $this->company->getKey(), 'category_id' => $category->getKey(), 'name' => 'Cap', 'sku' => 'CAP-1',
            'price' => 300, 'sale_price' => 300, 'cost_price' => 90, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1,
            'vat_rate' => 0, 'has_variants' => false, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $this->cap->getKey(), 'type' => 'opening', 'quantity' => 10]);

        $this->provider = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'is_active' => true,
        ]);
    }

    /** A confirmed order of $quantity caps (stock is taken out), with a courier parcel in the given state. */
    private function order(int $quantity = 5, string $parcel = CourierBooking::STATUS_IN_TRANSIT): Order
    {
        $customer = Customer::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Buyer', 'phone' => '01700000001']);
        $order = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(), 'customer_name' => 'Buyer',
            'order_date' => now()->toDateString(), 'status' => 'draft', 'source' => Order::SOURCE_ADMIN,
            'discount' => 0, 'vat' => 0, 'shipping_fee' => 0, 'paid_amount' => 0,
        ]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->cap->getKey(), 'quantity' => $quantity, 'unit_price' => 300, 'unit_cost' => 90]);
        app(OrderStatusWorkflowService::class)->transition($order->refresh(), Order::STAGE_CONFIRMED);

        $order->refresh();
        CourierBooking::query()->create([
            'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(), 'order_id' => $order->getKey(),
            'tracking_id' => 'TRK-'.$order->getKey(), 'provider_reference' => '9'.$order->getKey(), 'recipient_name' => 'Buyer', 'recipient_phone' => '01700000001',
            'recipient_address' => 'Dhaka', 'cod_amount' => 1500, 'status' => $parcel, 'booked_at' => now(),
        ]);
        $order->forceFill(['delivery_status' => $parcel])->saveQuietly();

        return $order->fresh();
    }

    private function webhook(Order $order, string $status): void
    {
        $booking = $order->latestCourierBooking()->first();
        $log = CourierWebhookLog::query()->create([
            'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(), 'event' => 'delivery_status',
            'delivery_id' => 'whk-'.$status.'-'.$order->getKey().'-'.uniqid(),
            'payload' => ['notification_type' => 'delivery_status', 'tracking_code' => $booking->tracking_id, 'status' => $status],
            'status' => 'queued',
        ]);
        app(CompanyContext::class)->clear();
        (new ProcessCourierWebhook($log->getKey()))->handle(app(CourierManager::class), app(CourierService::class), app(CompanyContext::class));
        app(CompanyContext::class)->set($this->company);
    }

    private function stock(): int
    {
        return (int) $this->cap->fresh()->stock;
    }

    public function test_a_returned_webhook_returns_the_order_and_lists_the_parcel_once(): void
    {
        $order = $this->order(5);

        $this->webhook($order, 'cancelled_return_received');
        $this->webhook($order, 'cancelled_return_received');

        $this->assertSame(Order::STATUS_RETURNED, $order->fresh()->status);
        $this->assertSame(5, $this->stock()); // goods stay out until staff count them
        $this->assertSame(1, CourierReturn::query()->count());
        $this->assertSame(CourierReturn::STATUS_EXPECTED, CourierReturn::query()->first()->status);
    }

    public function test_a_cancelled_webhook_cancels_the_order_and_lists_the_parcel(): void
    {
        $order = $this->order(5);

        $this->webhook($order, 'cancelled');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(10, $this->stock()); // a cancelled order gives its stock back at once
        $this->assertSame(1, CourierReturn::query()->count());
    }

    public function test_a_cancelled_parcel_that_never_left_is_cancelled_but_has_no_return_to_wait_for(): void
    {
        $order = $this->order(5, CourierBooking::STATUS_BOOKED);

        $this->webhook($order, 'cancelled');

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(0, CourierReturn::query()->count());
    }

    public function test_a_staff_status_change_on_the_booking_does_not_cancel_the_order(): void
    {
        $order = $this->order(5);

        app(CourierService::class)->updateStatus($order->latestCourierBooking()->first(), CourierBooking::STATUS_CANCELLED, 'Staff changed it.');

        $this->assertSame(Order::STATUS_CONFIRMED, $order->fresh()->status);
    }

    public function test_a_partly_delivered_parcel_coming_back_is_listed_once(): void
    {
        $order = $this->order(5);

        $this->webhook($order, 'partial_delivered');
        $this->assertSame(0, CourierReturn::query()->count());
        $this->webhook($order, 'partial_delivered_return_processing');
        $this->webhook($order, 'partial_delivered_return_received');

        $this->assertSame(1, CourierReturn::query()->count());
    }

    public function test_scanning_the_invoice_number_or_the_tracking_code_shows_the_order(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled_return_received');
        $booking = $order->latestCourierBooking()->first();

        Livewire::test(ScanReturns::class)
            ->set('code', strtolower($order->order_number))->call('scan')
            ->assertSet('orderId', $order->getKey())
            ->assertSee($order->order_number)
            ->assertSee('Cap')
            ->call('forget')
            ->set('code', $booking->tracking_id)->call('scan')
            ->assertSet('orderId', $order->getKey())
            ->call('forget')
            ->set('code', 'NOPE-1')->call('scan')
            ->assertSet('orderId', null);
    }

    public function test_staff_count_the_pieces_and_only_those_go_back_in_stock_and_the_parcel_is_closed(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled_return_received');
        $itemId = $order->items()->value('id');

        $page = Livewire::test(ScanReturns::class)
            ->set('code', $order->order_number)->call('scan')
            // The page offers everything that is left; staff change it to what they count.
            ->assertSet('counts.good_'.$itemId, 5)
            ->set('counts.good_'.$itemId, 2)->set('counts.damaged_'.$itemId, 1)
            ->call('save');

        $this->assertSame(7, $this->stock()); // 5 out, 2 good back; the damaged one is counted, not shelved
        $this->assertSame(1, StockMovement::query()->where('type', 'damage')->where('reference_id', $order->getKey())->count());
        $this->assertSame(CourierReturn::STATUS_EXPECTED, CourierReturn::query()->first()->status); // 2 pieces still to count

        $page->set('counts.good_'.$itemId, 2)->set('counts.damaged_'.$itemId, 0)->call('save');

        $this->assertSame(9, $this->stock());
        $this->assertSame(CourierReturn::STATUS_RECEIVED, CourierReturn::query()->first()->status);
        $this->assertNotNull(CourierReturn::query()->first()->resolved_at);
    }

    public function test_more_than_was_sold_is_refused(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled_return_received');
        $itemId = $order->items()->value('id');

        Livewire::test(ScanReturns::class)
            ->set('code', $order->order_number)->call('scan')
            ->set('counts.good_'.$itemId, 4)->set('counts.damaged_'.$itemId, 3)
            ->call('save');

        $this->assertSame(5, $this->stock());
        $this->assertSame(0, StockMovement::query()->where('type', 'return')->count());
    }

    public function test_a_delivered_order_a_customer_brings_back_is_marked_returned_with_a_reason_first(): void
    {
        $order = $this->order(5, CourierBooking::STATUS_DELIVERED);
        app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_DELIVERED);
        $itemId = $order->items()->value('id');

        Livewire::test(ScanReturns::class)
            ->set('code', $order->order_number)->call('scan')
            ->assertSee('Mark as Returned')
            ->call('markReturned') // a reason is needed
            ->assertSet('reason', '')
            ->set('reason', 'Customer brought it to the shop')->call('markReturned')
            ->assertSet('counts.good_'.$itemId, 5)
            ->call('save');

        $this->assertSame(Order::STATUS_RETURNED, $order->fresh()->status);
        $this->assertSame(10, $this->stock());
    }

    public function test_a_cancelled_orders_parcel_is_only_marked_received(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled');

        Livewire::test(ScanReturns::class)
            ->set('code', $order->order_number)->call('scan')
            ->call('confirmParcel');

        $this->assertSame(CourierReturn::STATUS_RECEIVED, CourierReturn::query()->first()->status);
        $this->assertSame(10, $this->stock()); // nothing added a second time
        $this->assertSame(0, StockMovement::query()->where('type', 'return')->count());
    }

    public function test_a_user_without_the_sales_permission_cannot_open_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]));

        $this->assertFalse(ScanReturns::canAccess());
    }
}
