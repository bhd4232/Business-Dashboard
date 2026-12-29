<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPaymentsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Customer Payment Pilot Co', 'slug' => 'customer-payment-pilot-co', 'invoice_prefix' => 'CPP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function payment(): CustomerPayment
    {
        $customer = Customer::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Customer',
            'phone' => '01711000066',
            'opening_balance' => 5000,
        ]);
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Cash',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);

        return CustomerPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $customer->getKey(),
            'account_id' => $account->getKey(),
            'amount' => 1500,
            'payment_date' => '2026-11-18',
            'method' => 'cash',
            'reference' => 'PILOT-1',
            'note' => 'Pilot payment note.',
        ]);
    }

    public function test_customer_payments_list_uses_compact_rows_and_phone_cards(): void
    {
        $payment = $this->payment();

        $this->get('/admin/sales/customer-payments')
            ->assertOk()
            ->assertSee($payment->payment_number)
            ->assertSee('Pilot Customer')
            ->assertSee('zz-list-page')
            ->assertSee('zz-payment-card', false);
    }

    public function test_customer_payment_view_create_and_edit_use_the_shared_cards(): void
    {
        $payment = $this->payment();

        $this->get('/admin/sales/customer-payments/'.$payment->getKey())
            ->assertOk()
            ->assertSee('Payment details')
            ->assertSee('Pilot payment note.')
            ->assertSee('zz-pd-head', false)
            // The amount stands once, in the header; the cards that repeated everything a third time are gone.
            ->assertSee('zz-payment-head-amount', false)
            ->assertDontSee('zz-pd-facts', false);

        $this->get('/admin/sales/customer-payments/create')
            ->assertOk()
            ->assertSee('Payment')
            ->assertSee('Note')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/sales/customer-payments/'.$payment->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_customer_payment_trash_uses_the_shared_card_language(): void
    {
        $payment = $this->payment();
        $payment->delete();

        $this->get('/admin/sales/customer-payments/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-payment-card', false)
            ->assertSee('Restore');
    }
}
