<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierBookingsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private CourierProvider $provider;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Courier Pilot Co', 'slug' => 'courier-pilot-co', 'invoice_prefix' => 'CPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $customer = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Pilot Buyer', 'phone' => '01711110000', 'is_active' => true,
        ]);
        $this->order = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(),
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT,
        ]);

        $this->provider = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Courier',
            'driver' => CourierProvider::DRIVER_MANUAL,
            'is_active' => true,
        ]);
    }

    private function booking(string $status, string $tracking, int $cod = 1500): CourierBooking
    {
        return CourierBooking::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_provider_id' => $this->provider->getKey(),
            'order_id' => $this->order->getKey(),
            'tracking_id' => $tracking,
            'recipient_name' => 'Pilot Recipient',
            'recipient_phone' => '01711110000',
            'recipient_address' => 'Dhaka',
            'cod_amount' => $cod,
            'delivery_fee_charged' => 120,
            'delivery_cost' => 80,
            'margin' => 40,
            'status' => $status,
            'booked_at' => now(),
        ]);
    }

    public function test_courier_bookings_list_has_kpis_tabs_compact_rows_and_phone_cards(): void
    {
        $active = $this->booking(CourierBooking::STATUS_IN_TRANSIT, 'TRK-PILOT-1');
        $delivered = $this->booking(CourierBooking::STATUS_DELIVERED, 'TRK-PILOT-2');

        $this->get('/admin/courier/courier-bookings')
            ->assertOk()
            ->assertSee('In transit')
            ->assertSee('Delivered this month')
            ->assertSee('Failed / returned')
            ->assertSee('COD due')
            ->assertSee('Active')
            ->assertSee('Problem')
            ->assertSee($active->tracking_id)
            ->assertSee($delivered->tracking_id)
            ->assertSee('zz-list-page')
            ->assertSee('zz-courier-card', false)
            // The margin is written only where there is one.
            ->assertSee('Margin');
    }

    public function test_courier_booking_view_uses_the_shared_identity_and_fact_cards(): void
    {
        $booking = $this->booking(CourierBooking::STATUS_BOOKED, 'TRK-PILOT-3');

        $this->get('/admin/courier/courier-bookings/'.$booking->getKey())
            ->assertOk()
            ->assertSee($booking->tracking_id)
            ->assertSee('Delivery Economics')
            // The amount is said once, in the header.
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-payment-head-amount', false)
            ->assertDontSee('zz-pd-facts', false)
            // No status change yet, so no empty log box. (The page's own tabs name the Status Logs page.)
            ->assertDontSee('zz-booking-logs', false);

        app(CourierService::class)->updateStatus($booking, CourierBooking::STATUS_IN_TRANSIT, 'Picked up');

        $this->get('/admin/courier/courier-bookings/'.$booking->getKey())
            ->assertOk()
            ->assertSee('zz-booking-logs', false)
            ->assertSee('Picked up');
    }
}
