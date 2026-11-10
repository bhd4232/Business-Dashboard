<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-10: a parcel booked by hand on the courier's own site/app is recorded on the order (Parcel ID,
 * Tracking ID, tracking link), and the customer's address is shown and copied in the Orders list and on the order form.
 */
class ManualCourierParcelTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Manual Parcel Co', 'slug' => 'manual-parcel-co', 'invoice_prefix' => 'MPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->customer = Customer::query()->create([
            'name' => 'Rahim', 'phone' => '01711234567', 'address' => 'House 12, Road 5, Dhanmondi, Dhaka-1205',
            'opening_balance' => 0, 'is_active' => true,
        ]);
    }

    private function order(): Order
    {
        return Order::query()->create([
            'customer_id' => $this->customer->getKey(), 'customer_name' => 'Rahim',
            'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN,
        ]);
    }

    private function provider(string $driver = CourierProvider::DRIVER_MANUAL, string $name = 'Sundarban'): CourierProvider
    {
        return CourierProvider::query()->create([
            'company_id' => $this->company->id, 'name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'driver' => $driver,
            'credentials' => [], 'settings' => [], 'is_active' => true,
        ]);
    }

    public function test_a_parcel_entered_by_hand_is_recorded_on_a_new_manual_booking(): void
    {
        $order = $this->order();
        $provider = $this->provider();

        $booking = app(CourierService::class)->recordManualParcel($order, [
            'courier_provider_id' => $provider->id,
            'parcel_id' => 'SB-778812',
            'tracking_id' => 'TRK-1',
            'tracking_link' => 'https://sundarban.test/track/778812',
        ]);

        $this->assertNotNull($booking);
        $this->assertSame('SB-778812', $booking->provider_reference);
        $this->assertSame('TRK-1', $booking->tracking_id);
        $this->assertSame(CourierBooking::STATUS_BOOKED, $booking->status);
        $this->assertSame($provider->id, (int) $booking->courier_provider_id);
        $this->assertSame(
            'https://sundarban.test/track/778812',
            app(CourierManager::class)->adapter($provider)->trackingUrl($booking),
        );
    }

    public function test_nothing_is_created_when_nothing_was_typed_and_an_existing_booking_is_updated_not_duplicated(): void
    {
        $order = $this->order();
        $this->provider();
        $service = app(CourierService::class);

        $this->assertNull($service->recordManualParcel($order, ['parcel_id' => '', 'tracking_id' => '', 'tracking_link' => '']));
        $this->assertSame(0, CourierBooking::query()->where('order_id', $order->id)->count());

        $service->recordManualParcel($order, ['parcel_id' => 'P-1']);
        $order = $order->fresh();
        $service->recordManualParcel($order, ['parcel_id' => 'P-2', 'tracking_link' => 'https://c.test/t/2']);

        $this->assertSame(1, CourierBooking::query()->where('order_id', $order->id)->count());
        $booking = CourierBooking::query()->where('order_id', $order->id)->first();
        $this->assertSame('P-2', $booking->provider_reference);
        $this->assertSame('https://c.test/t/2', $booking->tracking_link);
    }

    public function test_a_booking_made_through_a_courier_api_is_never_overwritten(): void
    {
        $order = $this->order();
        $steadfast = $this->provider(CourierProvider::DRIVER_STEADFAST, 'Steadfast');
        $booking = CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $steadfast->id, 'order_id' => $order->id,
            'tracking_id' => 'SFR1', 'provider_reference' => '188960559', 'recipient_name' => 'Rahim',
            'recipient_phone' => '01711234567', 'recipient_address' => 'Dhaka', 'cod_amount' => 500,
            'status' => CourierBooking::STATUS_BOOKED, 'booked_at' => now(),
        ]);

        $this->assertNull(app(CourierService::class)->recordManualParcel($order->fresh(), ['parcel_id' => 'HAND-1', 'tracking_id' => 'HAND']));
        $this->assertSame('188960559', $booking->fresh()->provider_reference);
        $this->assertSame('SFR1', $booking->fresh()->tracking_id);
    }

    public function test_the_edit_page_saves_and_shows_the_parcel_details(): void
    {
        $order = $this->order();
        $provider = $this->provider();

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])
            ->assertFormFieldIsVisible('manual_parcel_id')
            ->fillForm([
                'manual_courier_provider_id' => $provider->id,
                'manual_parcel_id' => 'SB-900',
                'manual_tracking_id' => 'TRK-900',
                'manual_tracking_link' => 'https://sundarban.test/track/900',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $booking = CourierBooking::query()->where('order_id', $order->id)->first();
        $this->assertSame('SB-900', $booking->provider_reference);
        $this->assertSame('https://sundarban.test/track/900', $booking->tracking_link);

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])
            ->assertFormSet([
                'manual_parcel_id' => 'SB-900',
                'manual_tracking_id' => 'TRK-900',
                'manual_tracking_link' => 'https://sundarban.test/track/900',
            ]);
    }

    public function test_an_order_whose_manual_courier_was_switched_off_can_still_be_saved(): void
    {
        $order = $this->order();
        $provider = $this->provider();
        app(CourierService::class)->recordManualParcel($order, ['courier_provider_id' => $provider->id, 'parcel_id' => 'P-1']);
        $provider->forceFill(['is_active' => false])->save();

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])
            ->assertFormSet(['manual_courier_provider_id' => $provider->id])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_the_parcel_section_is_hidden_for_a_courier_api_booking(): void
    {
        $order = $this->order();
        $steadfast = $this->provider(CourierProvider::DRIVER_STEADFAST, 'Steadfast');
        CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $steadfast->id, 'order_id' => $order->id,
            'tracking_id' => 'SFR1', 'recipient_name' => 'Rahim', 'recipient_phone' => '01711234567',
            'recipient_address' => 'Dhaka', 'cod_amount' => 500, 'status' => CourierBooking::STATUS_BOOKED, 'booked_at' => now(),
        ]);

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])->assertFormFieldIsHidden('manual_parcel_id');
    }

    public function test_the_orders_list_shows_the_customer_address_with_a_copy_click(): void
    {
        $this->order();

        Livewire::test(ListOrders::class)
            ->assertSee('House 12, Road 5, Dhanmondi, Dhaka-1205')
            ->assertSeeHtml('zz-ol-addr');
    }

    public function test_the_order_form_shows_the_customer_address_to_copy(): void
    {
        $order = $this->order();

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])
            ->assertSeeHtml('zz-addr-text')
            ->assertSee('House 12, Road 5, Dhanmondi, Dhaka-1205');

        Livewire::test(CreateOrder::class)
            ->fillForm(['customer_id' => $this->customer->id])
            ->assertSeeHtml('zz-addr-text')
            ->assertSee('House 12, Road 5, Dhanmondi, Dhaka-1205');
    }
}
