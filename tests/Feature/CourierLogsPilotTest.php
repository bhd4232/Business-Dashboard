<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierStatusLog;
use App\Models\CourierWebhookLog;
use App\Models\Customer;
use App\Models\CustomerBlacklist;
use App\Models\CustomerRiskEvent;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierLogsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private CourierProvider $provider;

    private Order $order;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Courier Logs Co', 'slug' => 'courier-logs-co', 'invoice_prefix' => 'CLC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->customer = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Logs Buyer', 'phone' => '01711112222', 'is_active' => true,
        ]);
        $this->order = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->customer->getKey(),
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT,
        ]);
        $this->provider = CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Logs Courier',
            'slug' => 'logs-courier', 'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true,
        ]);
    }

    private function booking(string $status = CourierBooking::STATUS_IN_TRANSIT): CourierBooking
    {
        return CourierBooking::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_provider_id' => $this->provider->getKey(),
            'order_id' => $this->order->getKey(),
            'tracking_id' => 'TRK-LOG-1',
            'recipient_name' => 'Logs Recipient',
            'recipient_phone' => '01711112222',
            'recipient_address' => 'Dhaka',
            'cod_amount' => 1200,
            'delivery_fee_charged' => 100,
            'delivery_cost' => 70,
            'margin' => 30,
            'status' => $status,
            'booked_at' => now(),
        ]);
    }

    public function test_returns_list_has_status_tabs_and_phone_cards(): void
    {
        $booking = $this->booking(CourierBooking::STATUS_RETURNED);

        CourierReturn::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_provider_id' => $this->provider->getKey(),
            'courier_booking_id' => $booking->getKey(),
            'provider_reference' => 'RET-9001',
            'reason' => 'Customer refused the parcel',
            'status' => CourierReturn::STATUS_REQUESTED,
            'requested_at' => now(),
        ]);

        $this->get('/admin/courier/courier-returns')
            ->assertOk()
            ->assertSee('TRK-LOG-1')
            ->assertSee('Customer refused the parcel')
            ->assertSee('Requested')
            ->assertSee('Completed')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }

    public function test_status_logs_use_real_status_tabs_and_phone_cards(): void
    {
        $booking = $this->booking();

        CourierStatusLog::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_booking_id' => $booking->getKey(),
            'from_status' => CourierBooking::STATUS_BOOKED,
            'to_status' => CourierBooking::STATUS_IN_TRANSIT,
            'note' => 'Picked up by the rider',
            'created_by' => $this->user->getKey(),
        ]);

        $this->get('/admin/courier/courier-status-logs')
            ->assertOk()
            ->assertSee('TRK-LOG-1')
            ->assertSee('Picked up by the rider')
            ->assertSee('In transit')
            ->assertSee('Problem')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }

    public function test_webhook_logs_have_status_tabs_and_phone_cards(): void
    {
        CourierWebhookLog::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_provider_id' => $this->provider->getKey(),
            'event' => 'delivery_status',
            'delivery_id' => 'WH-9001',
            'payload' => ['status' => 'delivered'],
            'status' => 'pending',
            'attempts' => 2,
        ]);

        $this->get('/admin/courier/courier-webhook-logs')
            ->assertOk()
            ->assertSee('WH-9001')
            ->assertSee('delivery_status')
            ->assertSee('Processed')
            ->assertSee('Ignored')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }

    public function test_blacklists_have_scope_tabs_and_open_form_cards(): void
    {
        $blacklist = CustomerBlacklist::query()->create([
            'company_id' => $this->company->getKey(),
            'phone' => '01711113333',
            'reason' => 'Repeated fake orders',
            'is_active' => true,
            'created_by' => $this->user->getKey(),
        ]);

        $this->get('/admin/courier/customer-blacklists')
            ->assertOk()
            ->assertSee('01711113333')
            ->assertSee('Repeated fake orders')
            ->assertSee('Inactive')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');

        $this->get('/admin/courier/customer-blacklists/create')
            ->assertOk()
            ->assertSee('Blacklist Entry')
            ->assertSee('zz-pv zz-pf-card');

        $this->get('/admin/courier/customer-blacklists/'.$blacklist->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card');
    }

    public function test_risk_events_have_direction_tabs_and_phone_cards(): void
    {
        $profile = CustomerRiskProfile::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $this->customer->getKey(),
            'phone' => '01711112222',
            'risk_score' => 70,
            'risk_level' => CustomerRiskProfile::LEVEL_HIGH,
        ]);

        CustomerRiskEvent::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_risk_profile_id' => $profile->getKey(),
            'customer_id' => $this->customer->getKey(),
            'order_id' => $this->order->getKey(),
            'event_type' => 'order_returned',
            'score_change' => -20,
            'metadata' => ['return_reason' => 'refused'],
        ]);

        $this->get('/admin/courier/customer-risk-events')
            ->assertOk()
            ->assertSee('Logs Buyer')
            ->assertSee('Order Returned')
            ->assertSee('Score reduced')
            ->assertSee('Score raised')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }

    public function test_risk_profiles_have_level_tabs_and_phone_cards(): void
    {
        CustomerRiskProfile::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $this->customer->getKey(),
            'phone' => '01711112222',
            'total_courier_orders' => 12,
            'success_ratio' => 66.67,
            'return_ratio' => 25.00,
            'cancel_ratio' => 8.33,
            'risk_score' => 68,
            'risk_level' => CustomerRiskProfile::LEVEL_HIGH,
            'evaluated_at' => now(),
        ]);

        $this->get('/admin/courier/customer-risk-profiles')
            ->assertOk()
            ->assertSee('Logs Buyer')
            ->assertSee('High Risk')
            ->assertSee('66.7%')
            ->assertSee('Blacklisted')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }

    public function test_merchant_dashboard_has_interactive_recent_return_and_consignment_rows(): void
    {
        $booking = $this->booking(CourierBooking::STATUS_IN_TRANSIT);

        CourierReturn::query()->create([
            'company_id' => $this->company->getKey(),
            'courier_provider_id' => $this->provider->getKey(),
            'courier_booking_id' => $booking->getKey(),
            'reason' => 'Dashboard return reason',
            'status' => CourierReturn::STATUS_REQUESTED,
            'requested_at' => now(),
        ]);

        $this->get('/admin/courier/courier-merchant-dashboard')
            ->assertOk()
            ->assertSee('zz-atlas-page')
            ->assertSee('zz-atlas-recents')
            ->assertSee('zz-atlas-table-head')
            ->assertSee('zz-atlas-drail')
            ->assertSee('zz-atlas-rrail')
            ->assertSee('zz-atlas-record')
            ->assertSee('zz-atlas-rrow')
            ->assertSee('zz-atlas-rchev')
            ->assertSee('Queue')
            ->assertSee('Consignment')
            ->assertSee('Dashboard return reason');
    }

    public function test_handover_sheet_has_compact_totals_rows_and_phone_cards(): void
    {
        $booking = $this->booking(CourierBooking::STATUS_BOOKED);

        $this->get('/admin/courier/courier-handover-sheet')
            ->assertOk()
            ->assertSee('zz-ho-page')
            ->assertSee('zz-ho-stats')
            ->assertSee('zz-ho-table')
            ->assertSee('zz-ho-cards')
            ->assertSee($booking->order->order_number)
            ->assertSee('Logs Recipient');
    }

    public function test_risk_reviews_have_status_tabs_and_one_primary_action(): void
    {
        CustomerRiskReview::query()->create([
            'company_id' => $this->company->getKey(),
            'order_id' => $this->order->getKey(),
            'customer_id' => $this->customer->getKey(),
            'approval_type' => CustomerRiskReview::TYPE_OWNER,
            'risk_level' => CustomerRiskProfile::LEVEL_HIGH,
            'risk_score' => 68,
            'status' => CustomerRiskReview::STATUS_PENDING,
            'reason' => 'High COD first order',
            'requested_by' => $this->user->getKey(),
        ]);

        $this->get('/admin/courier/customer-risk-reviews')
            ->assertOk()
            ->assertSee('Logs Buyer')
            ->assertSee('High COD first order')
            ->assertSee('Owner Approval')
            ->assertSee('Rejected')
            ->assertSee('zz-list-page')
            ->assertSee('zz-cl-card');
    }
}
