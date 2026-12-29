<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerRiskEvents\Pages\ListCustomerRiskEvents;
use App\Filament\Resources\CustomerRiskProfiles\Pages\ListCustomerRiskProfiles;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerBlacklist;
use App\Models\CustomerRiskEvent;
use App\Models\CustomerRiskProfile;
use App\Models\CustomerRiskReview;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The risk profile, review, event and blacklist lists: what a row says, on a desk and as a phone card. */
class CustomerRiskListsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Order $order;

    private CustomerRiskProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Risk List Co', 'slug' => 'risk-list-co', 'invoice_prefix' => 'RLC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->customer = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Risky Buyer', 'phone' => '01711110000', 'is_active' => true,
        ]);
        $this->order = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->customer->getKey(),
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT,
        ]);
        $this->profile = CustomerRiskProfile::query()->updateOrCreate(
            ['company_id' => $this->company->getKey(), 'customer_id' => $this->customer->getKey()],
            ['phone' => '01711110000', 'total_courier_orders' => 12, 'success_ratio' => 33.3, 'risk_score' => 35, 'risk_level' => CustomerRiskProfile::LEVEL_HIGH],
        );
    }

    public function test_profiles_name_the_customer_with_the_phone_and_open_the_customer(): void
    {
        $this->get('/admin/courier/customer-risk-profiles')
            ->assertOk()
            ->assertSee('Risky Buyer')
            ->assertSee('01711110000')
            ->assertSee('High Risk')
            ->assertSee('33.3%')
            ->assertSee('zz-rcard', false)
            ->assertSee('/admin/sales/customers/'.$this->customer->getKey(), false);

        Livewire::test(ListCustomerRiskProfiles::class)
            ->searchTable('01711110000')
            ->assertCanSeeTableRecords([$this->profile]);
    }

    public function test_reviews_have_a_phone_card_with_the_decision_buttons(): void
    {
        CustomerRiskReview::query()->create([
            'company_id' => $this->company->getKey(), 'order_id' => $this->order->getKey(), 'customer_id' => $this->customer->getKey(),
            'approval_type' => CustomerRiskReview::TYPE_MANAGER, 'risk_level' => CustomerRiskProfile::LEVEL_HIGH,
            'risk_score' => 35, 'status' => CustomerRiskReview::STATUS_PENDING,
        ]);

        $this->get('/admin/courier/customer-risk-reviews')
            ->assertOk()
            ->assertSee($this->order->order_number)
            ->assertSee('Manager Approval')
            ->assertSee('Approve')
            ->assertSee('Reject')
            ->assertSee('zz-rcard', false);
    }

    public function test_events_name_the_customer_and_say_what_happened_in_words(): void
    {
        $returned = CustomerRiskEvent::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->customer->getKey(), 'order_id' => $this->order->getKey(),
            'event_type' => 'order_returned', 'score_change' => -15, 'metadata' => ['delivery_status' => 'returned'],
        ]);
        $checked = CustomerRiskEvent::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->customer->getKey(),
            'event_type' => 'external_courier_fraud_check',
            'metadata' => ['steadfast' => ['total' => 9, 'success' => 8], 'pathao' => ['total' => 3, 'success' => 3], 'overall_success_ratio' => 91.7],
        ]);

        $this->get('/admin/courier/customer-risk-events')
            ->assertOk()
            ->assertSee('Risky Buyer')
            ->assertSee('Returned')
            ->assertSee('−15')
            ->assertSee('Courier fraud check')
            ->assertSee('12 parcels, 11 delivered')
            ->assertDontSee('external_courier_fraud_check');

        Livewire::test(ListCustomerRiskEvents::class)
            ->searchTable('Risky')
            ->assertCanSeeTableRecords([$returned, $checked]);
    }

    public function test_blacklist_has_a_phone_card(): void
    {
        CustomerBlacklist::query()->create([
            'company_id' => $this->company->getKey(), 'phone' => '01722220000', 'reason' => 'Refused parcels', 'is_active' => true,
        ]);

        $this->get('/admin/courier/customer-blacklists')
            ->assertOk()
            ->assertSee('Refused parcels')
            ->assertSee('Risk List Co')
            ->assertSee('zz-rcard', false);

        $this->get('/admin/courier/customer-blacklists/create')->assertOk()->assertSeeInOrder(['IP address', 'Reason', 'All companies (global)', 'Is active']);
    }
}
