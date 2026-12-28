<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-12-24: staff type how many cartons a parcel goes in when booking (1 if they type nothing), and
 * every carton after the first gets a printed sticker ("2/3") with the courier's parcel ID.
 */
class CourierLotStickerTest extends TestCase
{
    use RefreshDatabase;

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
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->steadfast = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast',
            'driver' => CourierProvider::DRIVER_STEADFAST, 'credentials' => ['api_key' => 'k', 'secret_key' => 's'],
            'settings' => [], 'is_active' => true, 'is_default' => true,
        ]);
    }

    public function test_the_lots_typed_at_booking_are_sent_saved_and_printed(): void
    {
        $this->fakeSteadfast();
        $order = $this->order();

        Livewire::test(ListOrders::class)
            ->mountTableAction('bookCourier', $order)
            ->setTableActionData(['total_lot' => 3])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $booking = $order->fresh()->latestCourierBooking;
        $this->assertSame(3, $booking->lotCount());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'create_order') && (int) $request['total_lot'] === 3);

        $this->get(route('orders.lot-stickers', ['order' => $order]))->assertOk()
            ->assertSee('2/3')->assertSee('3/3')->assertDontSee('1/3')
            ->assertSee('1424107')->assertSee($order->order_number)->assertSee('Lot Buyer')
            // The courier scans the sticker, so the barcode is its own parcel ID.
            ->assertSee('aria-label="1424107"', false)->assertDontSee('aria-label="'.$order->order_number.'"', false);
        $this->get(route('orders.print', ['order' => $order]))->assertOk()->assertSee('Lot: <strong>1/3</strong>', false)
            // The owner keeps the invoice as it was: it and its cut slip carry the invoice number.
            ->assertSeeInOrder(['aria-label="'.$order->order_number.'"', 'id="courier-slip"', 'aria-label="'.$order->order_number.'"'], false)
            ->assertDontSee('aria-label="1424107"', false);
    }

    public function test_the_barcode_is_the_invoice_number_until_a_live_booking_has_a_parcel_id(): void
    {
        $order = $this->order();
        $this->assertSame($order->order_number, $order->parcelBarcodeValue());

        app(CourierService::class)->createManualBooking($order, []);
        $this->assertSame($order->order_number, $order->fresh()->parcelBarcodeValue());

        $booking = $order->fresh()->latestCourierBooking;
        $booking->update(['provider_reference' => 'CN-7781']);
        $this->assertSame('CN-7781', $order->fresh()->parcelBarcodeValue());

        $booking->update(['status' => CourierBooking::STATUS_CANCELLED]);
        $this->assertSame($order->order_number, $order->fresh()->parcelBarcodeValue());
    }

    public function test_nothing_typed_is_one_lot_with_no_sticker(): void
    {
        $this->fakeSteadfast();
        $order = $this->order();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('bookSteadfast', data: ['courier_provider_id' => $this->steadfast->getKey(), 'total_lot' => null])
            ->assertHasNoActionErrors()
            ->assertActionHidden('lotStickers')
            ->assertActionVisible('courierLots');

        $this->assertSame(1, $order->fresh()->latestCourierBooking->lotCount());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'create_order') && (int) $request['total_lot'] === 1);
        $this->get(route('orders.print', ['order' => $order]))->assertOk()->assertDontSee('Lot: <strong>', false);
    }

    public function test_the_number_of_lots_can_be_changed_after_booking_and_a_manual_parcel_has_them_too(): void
    {
        $order = $this->order();
        app(CourierService::class)->createManualBooking($order, ['total_lot' => 2]);
        $this->assertSame(2, $order->fresh()->latestCourierBooking->lotCount());

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('courierLots', data: ['total_lot' => 4])
            ->assertHasNoActionErrors()
            ->assertActionVisible('lotStickers');

        $this->assertSame(4, $order->fresh()->latestCourierBooking->lotCount());
        $this->get(route('orders.lot-stickers', ['order' => $order]))->assertOk()->assertSee('2/4')->assertSee('4/4');
    }

    private function fakeSteadfast(): void
    {
        Http::fake(['*create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => 'LOT01', 'status' => 'in_review']])]);
    }

    private function order(): Order
    {
        $customer = Customer::query()->create(['name' => 'Lot Buyer', 'phone' => '01700000009', 'address' => 'Mirpur, Dhaka', 'opening_balance' => 0, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Box item', 'sku' => 'LOT-ITEM', 'price' => 100, 'sale_price' => 100, 'cost_price' => 50, 'stock' => 0, 'is_active' => true]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'purchase', 'quantity' => 50]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => 24, 'unit_price' => 100]);
        $order->update(['status' => Order::STATUS_CONFIRMED]);

        return $order->refresh();
    }
}
