<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner request 2026-11-07: every order shows the courier's tracking link with a copy button. A saved "Tracking URL
 * Template" wins; without one, couriers whose public tracking page is known supply the link themselves.
 */
class CourierTrackingLinkTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Link Co', 'slug' => 'link-co', 'invoice_prefix' => 'LNK',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
    }

    private function booking(string $driver, string $tracking, array $settings = [], ?string $phone = '01711234567'): CourierBooking
    {
        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01711234567', 'opening_balance' => 0, 'is_active' => true]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'customer_name' => 'Rahim', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        $order->forceFill(['status' => Order::STATUS_PROCESSING])->saveQuietly();

        $provider = CourierProvider::query()->create([
            'company_id' => $this->company->id, 'name' => ucfirst($driver), 'slug' => $driver.'-'.uniqid(), 'driver' => $driver,
            'credentials' => [], 'settings' => $settings, 'is_active' => true,
        ]);

        return CourierBooking::query()->create([
            'company_id' => $this->company->id, 'courier_provider_id' => $provider->id, 'order_id' => $order->id,
            'tracking_id' => $tracking, 'provider_reference' => '188960559', 'recipient_name' => 'Rahim', 'recipient_phone' => $phone,
            'recipient_address' => 'Dhaka', 'cod_amount' => 500, 'status' => CourierBooking::STATUS_BOOKED, 'booked_at' => now(),
        ]);
    }

    private function url(CourierBooking $booking): ?string
    {
        return app(CourierManager::class)->adapter($booking->provider)->trackingUrl($booking);
    }

    public function test_steadfast_and_redx_have_a_link_without_any_template(): void
    {
        $this->assertSame('https://steadfast.com.bd/t/SFR261105STCE8F6698D', $this->url($this->booking(CourierProvider::DRIVER_STEADFAST, 'SFR261105STCE8F6698D')));
        $this->assertSame('https://redx.com.bd/track-global-parcel/?trackingId=RX1', $this->url($this->booking(CourierProvider::DRIVER_REDX, 'RX1')));
    }

    public function test_pathao_needs_the_receivers_phone(): void
    {
        $this->assertSame(
            'https://merchant.pathao.com/tracking?consignment_id=DL1&phone=01711234567',
            $this->url($this->booking(CourierProvider::DRIVER_PATHAO, 'DL1')),
        );
        $this->assertNull($this->url($this->booking(CourierProvider::DRIVER_PATHAO, 'DL2', phone: null)));
    }

    public function test_a_saved_template_wins_and_knows_reference_and_phone(): void
    {
        $booking = $this->booking(CourierProvider::DRIVER_STEADFAST, 'SFR1', ['tracking_url' => 'https://x.test/{tracking_id}/{reference}/{phone}']);

        $this->assertSame('https://x.test/SFR1/188960559/01711234567', $this->url($booking));
    }

    public function test_a_courier_with_no_known_page_and_no_template_has_no_link(): void
    {
        $this->assertNull($this->url($this->booking(CourierProvider::DRIVER_ECOURIER, 'EC1')));
    }

    public function test_the_order_page_shows_the_tracking_link_with_copy_buttons(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $booking = $this->booking(CourierProvider::DRIVER_STEADFAST, 'SFR1');

        \Livewire\Livewire::test(\App\Filament\Resources\Orders\Pages\ViewOrder::class, ['record' => $booking->order_id])
            ->assertSee('Copy tracking link')
            ->assertSee('steadfast.com.bd/t/SFR1', false)
            ->assertSee('Click to copy the parcel ID');
    }

    public function test_the_provider_form_has_a_logo_upload(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $booking = $this->booking(CourierProvider::DRIVER_STEADFAST, 'SFR1');

        \Livewire\Livewire::test(\App\Filament\Resources\CourierProviders\Pages\EditCourierProvider::class, ['record' => $booking->courier_provider_id])
            ->assertFormFieldExists('settings.logo');
    }
}
