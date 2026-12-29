<?php

namespace Tests\Feature;

use App\Filament\Pages\CourierPaymentHistory;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierStatusLog;
use App\Models\CourierWebhookLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/** The status log, return, webhook log and settlement lists of the courier section. */
class CourierLogListsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private CourierProvider $provider;

    private CourierBooking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Courier Log Co', 'slug' => 'courier-log-co', 'invoice_prefix' => 'CLC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);

        $customer = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Log Buyer', 'phone' => '01711110000', 'is_active' => true,
        ]);
        $order = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(),
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT,
        ]);
        $this->provider = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Log Courier',
            'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true,
        ]);
        $this->booking = CourierBooking::query()->create([
            'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(),
            'order_id' => $order->getKey(), 'tracking_id' => 'TRK-LOG-1', 'recipient_name' => 'Log Recipient',
            'recipient_phone' => '01711110000', 'recipient_address' => 'Dhaka', 'cod_amount' => 1500,
            'status' => CourierBooking::STATUS_IN_TRANSIT, 'booked_at' => now(),
        ]);
    }

    public function test_status_log_names_both_states_in_words_and_links_to_the_booking(): void
    {
        CourierStatusLog::query()->create([
            'company_id' => $this->company->getKey(), 'courier_booking_id' => $this->booking->getKey(),
            'from_status' => CourierBooking::STATUS_BOOKED, 'to_status' => CourierBooking::STATUS_IN_TRANSIT,
        ]);

        $this->get('/admin/courier/courier-status-logs')
            ->assertOk()
            ->assertSee('TRK-LOG-1')
            ->assertSee('In Transit')
            ->assertSee('Before: Booked')
            ->assertSee('zz-rcard', false)
            ->assertSee('/admin/courier/courier-bookings/'.$this->booking->getKey(), false);
    }

    public function test_return_list_has_a_phone_card(): void
    {
        CourierReturn::query()->create([
            'company_id' => $this->company->getKey(), 'courier_booking_id' => $this->booking->getKey(),
            'courier_provider_id' => $this->provider->getKey(), 'status' => CourierReturn::STATUS_REQUESTED,
            'provider_reference' => 'RET-77', 'reason' => 'Customer refused', 'requested_at' => now(),
        ]);

        $this->get('/admin/courier/courier-returns')
            ->assertOk()
            ->assertSee('TRK-LOG-1')
            ->assertSee('RET-77')
            ->assertSee('Customer refused')
            ->assertSee('zz-rcard', false);
    }

    public function test_webhook_log_shows_the_state_in_words_and_attempts_only_when_retried(): void
    {
        CourierWebhookLog::query()->create([
            'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(),
            'event' => 'delivery_status', 'delivery_id' => 'evt-1', 'payload' => [], 'status' => 'failed',
            'attempts' => 3, 'error' => 'No booking matches.',
        ]);

        $this->get('/admin/courier/courier-webhook-logs')
            ->assertOk()
            ->assertSee('delivery_status')
            ->assertSee('Failed')
            ->assertSee('Attempts: 3')
            ->assertSee('No booking matches.')
            ->assertSee('zz-rcard', false);
    }

    public function test_settlements_show_named_columns_and_the_rest_stay_in_view(): void
    {
        $steadfast = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Steadfast',
            'driver' => CourierProvider::DRIVER_STEADFAST, 'is_active' => true,
        ]);
        Cache::put('courier-payments:'.$steadfast->getKey(), [[
            'payment_id' => 'SFC-1', 'amount' => 5800, 'charges' => 160, 'total' => 5640,
            'status_label' => 'Paid', 'due_bills' => 0, 'created_at' => '2026-12-20T10:00:00+06:00',
        ]], now()->addHour());

        $this->get('/admin/courier/courier-payment-history')
            ->assertOk()
            ->assertSee('Payment ID')
            ->assertSee('SFC-1')
            ->assertSee('5,800')
            ->assertSee('20 Dec 2026');

        // Due bills is not one of the six listed columns; it waits behind the column button.
        Livewire::test(CourierPaymentHistory::class)
            ->assertCanRenderTableColumn('total')
            ->assertCanNotRenderTableColumn('due_bills')
            ->assertActionVisible(TestAction::make('refresh')->table());
    }

    public function test_without_a_steadfast_courier_the_page_offers_to_set_one_up(): void
    {
        $this->get('/admin/courier/courier-payment-history')
            ->assertOk()
            ->assertSee('Set up a courier');

        Livewire::test(CourierPaymentHistory::class)->assertActionHidden(TestAction::make('refresh')->table());
    }
}
