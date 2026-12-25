<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Reports\Definitions\SalesReport;
use App\Reports\ReportFilters;
use App\Services\CompanyContext;
use App\Services\CourierService;
use App\Services\ReportService;
use App\Services\SteadfastCourierClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Owner report 2026-12-17: the courier takes its delivery charge and a COD charge (1% of the cash it collects) out of
 * what it pays back, but neither reached the order's costs or the reports. A ৳650 order (৳540 goods + ৳110 delivery)
 * with ৳110 paid in advance sends ৳540 to collect; the courier charges ৳60 and 1% of ৳540.
 */
class CourierCostTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'cost-token';

    private Company $company;

    private CourierProvider $steadfast;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$this->company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        $this->actingAs($user);

        $this->steadfast = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Steadfast',
            'slug' => 'steadfast',
            'driver' => CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'k', 'secret_key' => 's', 'webhook_secret' => self::TOKEN],
            'settings' => [
                'delivery_fees' => ['inside' => 110, 'outside' => 150],
                'delivery_costs' => ['inside' => 60, 'outside' => 110],
                'return_costs' => ['inside' => 50],
                'cod_charge_percent' => 1,
            ],
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    public function test_a_booking_puts_the_delivery_charge_and_the_cod_charge_on_the_order(): void
    {
        $order = $this->bookedOrder();

        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));
        $this->assertEqualsWithDelta(65.40, $order->fresh()->totalCost(), 0.001);
        // Profit = 650 - 300 goods cost - 65.40 courier.
        $this->assertEqualsWithDelta(284.60, $order->fresh()->profit(), 0.001);
    }

    public function test_the_charge_the_courier_reports_replaces_the_rate(): void
    {
        $order = $this->bookedOrder();

        $this->sendCallback($order, 'delivered', 70)->assertOk();

        $this->assertSame(CourierBooking::STATUS_DELIVERED, $order->latestCourierBooking()->first()->status);
        $this->assertSame('70.00', (string) $order->latestCourierBooking()->first()->courier_charge);
        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '70.00'], $this->autoCosts($order));
    }

    public function test_a_returned_parcel_has_the_return_cost_and_no_cod_charge(): void
    {
        $order = $this->bookedOrder();
        $booking = $order->latestCourierBooking()->first();
        $service = app(CourierService::class);
        $service->updateStatus($booking, CourierBooking::STATUS_IN_TRANSIT);
        $service->updateStatus($booking->fresh(), CourierBooking::STATUS_RETURNED);

        $this->assertSame(['courier_delivery' => '50.00'], $this->autoCosts($order));
    }

    public function test_a_booking_cancelled_before_pickup_costs_nothing(): void
    {
        $order = $this->bookedOrder();
        app(CourierService::class)->updateStatus($order->latestCourierBooking()->first(), CourierBooking::STATUS_CANCELLED);

        $this->assertSame([], $this->autoCosts($order));
    }

    public function test_a_cost_typed_by_staff_counts_instead_of_the_automatic_one(): void
    {
        $order = $this->bookedOrder();

        $typed = $order->costs()->create(['cost_head' => OrderCost::HEAD_COURIER_DELIVERY, 'amount' => 80, 'note' => 'Steadfast invoice']);
        $this->assertSame(['cod' => '5.40'], $this->autoCosts($order));
        $this->assertEqualsWithDelta(85.40, $order->fresh()->totalCost(), 0.001, 'Never both the typed and the automatic charge.');

        $typed->delete();
        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));
    }

    public function test_the_sales_and_profit_reports_include_the_courier_costs(): void
    {
        $order = $this->bookedOrder();
        $from = now()->subDay();
        $to = now()->addDay();

        $sales = collect((new SalesReport)->rows(new ReportFilters($from, $to)))->firstWhere('invoice', $order->order_number);
        $this->assertEqualsWithDelta(110.0, $sales['delivery_charge'], 0.001);
        $this->assertEqualsWithDelta(60.0, $sales['courier_cost'], 0.001);
        $this->assertEqualsWithDelta(5.40, $sales['cod_charge'], 0.001);
        $this->assertEqualsWithDelta(584.60, $sales['net'], 0.001);

        $profit = app(ReportService::class)->profitForExport($from, $to)->collect()->where('invoice', $order->order_number);
        $this->assertEqualsWithDelta(650.0, $profit->sum('revenue'), 0.001);
        $this->assertEqualsWithDelta(365.40, $profit->sum('cost'), 0.001);
        $this->assertEqualsWithDelta(284.60, $profit->sum('profit'), 0.001, 'The report profit equals the order profit.');
    }

    public function test_the_command_fills_past_bookings_only_with_apply(): void
    {
        $order = $this->bookedOrder();
        DB::table('order_costs')->delete();

        $this->artisan('couriers:sync-costs')->assertSuccessful();
        $this->assertSame([], $this->autoCosts($order));

        $this->artisan('couriers:sync-costs --apply')->assertSuccessful();
        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));

        $this->artisan('couriers:sync-costs --apply')->expectsOutputToContain('1 already right')->assertSuccessful();
        $this->assertSame(2, OrderCost::query()->count());
    }

    public function test_an_order_with_no_zone_takes_the_zone_found_in_the_delivery_address(): void
    {
        $this->company->update(['settings' => [...(array) $this->company->settings, 'shipping_zones' => ['inside' => ['Mirpur'], 'outside' => ['Chattogram'], 'suburb' => []]]]);
        $order = $this->bookedOrder();
        $booking = $order->latestCourierBooking()->first();
        // As an order typed with its own delivery charge is left: no zone. The courier was given a Mirpur address.
        DB::table('orders')->where('id', $order->getKey())->update(['shipping_zone' => null]);
        DB::table('courier_bookings')->where('id', $booking->getKey())->update(['recipient_address' => 'House 3, Mirpur 10', 'delivery_cost' => null]);
        DB::table('order_costs')->delete();

        $this->artisan('couriers:sync-costs --apply')->doesntExpectOutputToContain('no delivery zone')->assertSuccessful();
        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '60.00'], $this->autoCosts($order), 'Inside rate, not the Outside one.');

        // Nothing names the area: the Outside rate, and the command says so.
        DB::table('courier_bookings')->where('id', $booking->getKey())->update(['recipient_address' => 'Somewhere', 'delivery_cost' => null]);
        DB::table('order_costs')->delete();
        $this->artisan('couriers:sync-costs --apply')->expectsOutputToContain('1 parcel(s) have no delivery zone')->assertSuccessful();
        $this->assertSame('110.00', $this->autoCosts($order)['courier_delivery']);
    }

    public function test_a_rate_changed_later_never_rewrites_what_past_parcels_cost(): void
    {
        $order = $this->bookedOrder();
        $booking = $order->latestCourierBooking()->first();
        $settings = $this->steadfast->settings;
        $settings['delivery_costs'] = ['inside' => 75, 'outside' => 130];
        $settings['cod_charge_percent'] = 2;
        $this->steadfast->update(['settings' => $settings]);

        // A status change, a new amount to collect and the command all keep what the parcel was first given.
        $service = app(CourierService::class);
        $service->updateStatus($booking->fresh(), CourierBooking::STATUS_IN_TRANSIT);
        $this->assertSame(['cod' => '5.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));
        $service->recordCodChange($booking->fresh(), 440);
        $this->assertSame(['cod' => '4.40', 'courier_delivery' => '60.00'], $this->autoCosts($order), 'The new amount at the old percent.');
        $this->artisan('couriers:sync-costs --apply')->expectsOutputToContain('1 already right')->assertSuccessful();
        $this->assertSame(['cod' => '4.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));

        // Only when asked: a rate typed wrong is put right.
        $this->artisan('couriers:sync-costs --refresh-rates')->expectsOutputToContain('Would update the courier costs of (run again with --apply) 1')->assertSuccessful();
        $this->assertSame(['cod' => '4.40', 'courier_delivery' => '60.00'], $this->autoCosts($order));
        $this->artisan('couriers:sync-costs --apply --refresh-rates')->assertSuccessful();
        $this->assertSame(['cod' => '8.80', 'courier_delivery' => '75.00'], $this->autoCosts($order));
    }

    public function test_a_return_charge_stays_when_the_return_rate_is_changed_later(): void
    {
        $order = $this->bookedOrder();
        $booking = $order->latestCourierBooking()->first();
        app(CourierService::class)->updateStatus($booking, CourierBooking::STATUS_RETURNED);
        $this->assertSame(['courier_delivery' => '50.00'], $this->autoCosts($order));

        $settings = $this->steadfast->settings;
        $settings['return_costs'] = ['inside' => 90];
        $this->steadfast->update(['settings' => $settings]);
        $this->artisan('couriers:sync-costs --apply')->assertSuccessful();

        $this->assertSame(['courier_delivery' => '50.00'], $this->autoCosts($order));
    }

    public function test_the_report_counts_only_what_would_really_be_written(): void
    {
        $order = $this->bookedOrder();
        $order->costs()->create(['cost_head' => OrderCost::HEAD_COURIER_DELIVERY, 'amount' => 80, 'note' => 'Typed']);

        $this->artisan('couriers:sync-costs')
            ->expectsOutputToContain('(run again with --apply) 0 booking(s); 1 already right.')
            ->expectsOutputToContain('delivery charge Tk 0.00 on 0 parcel(s), COD charge Tk 5.40 on 1 parcel(s).')
            ->assertSuccessful();

        // A parcel cancelled before pickup costs nothing: it is not reported as a missing rate.
        app(CourierService::class)->updateStatus($order->latestCourierBooking()->first(), CourierBooking::STATUS_CANCELLED);
        $this->artisan('couriers:sync-costs')->doesntExpectOutputToContain('no delivery charge known')->assertSuccessful();
    }

    private function bookedOrder(): Order
    {
        $customer = Customer::query()->create(['name' => 'Cost Buyer', 'phone' => '01700000001', 'address' => 'Mirpur, Dhaka', 'opening_balance' => 0, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Lipstick', 'sku' => 'LIP-COST', 'price' => 540, 'sale_price' => 540, 'cost_price' => 300, 'stock' => 0, 'is_active' => true]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'purchase', 'quantity' => 5]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT, 'shipping_zone' => 'inside', 'shipping_fee' => 110]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => 1, 'unit_price' => 540, 'unit_cost' => 300]);
        OrderPayment::query()->create(['order_id' => $order->getKey(), 'type' => OrderPayment::TYPE_ADVANCE, 'method' => 'cash', 'amount' => 110]);
        $order->update(['status' => Order::STATUS_CONFIRMED]);
        $order->refresh();
        $this->assertEqualsWithDelta(540.0, $order->courierCodAmount(), 0.001);

        Http::fake([
            SteadfastCourierClient::DEFAULT_BASE_URL.'/create_order' => Http::response([
                'status' => 200,
                'message' => 'Consignment has been created successfully.',
                'consignment' => ['consignment_id' => 1424107, 'invoice' => $order->order_number, 'tracking_code' => 'COST01', 'status' => 'in_review', 'cod_amount' => 540],
            ]),
        ]);
        app(CourierService::class)->createSteadfastBooking($order, $this->steadfast, ['recipient_address' => 'Dhaka', 'cod_amount' => 540, 'delivery_type' => 0]);

        return $order->refresh();
    }

    /** @return array<string, string> the order's automatic courier costs by head */
    private function autoCosts(Order $order): array
    {
        $rows = OrderCost::query()->where('order_id', $order->getKey())->whereNotNull('courier_booking_id')->orderBy('cost_head')->get();

        return $rows->mapWithKeys(fn (OrderCost $cost): array => [$cost->cost_head => (string) $cost->amount])->all();
    }

    private function sendCallback(Order $order, string $status, float $charge)
    {
        return $this->call('POST', route('couriers.webhook', $this->steadfast), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN,
        ], json_encode([
            'notification_type' => 'delivery_status',
            'consignment_id' => 1424107,
            'invoice' => $order->order_number,
            'cod_amount' => 540,
            'status' => $status,
            'delivery_charge' => $charge,
            'tracking_message' => 'Status: '.$status,
            'updated_at' => now()->toDateTimeString(),
        ]));
    }
}
