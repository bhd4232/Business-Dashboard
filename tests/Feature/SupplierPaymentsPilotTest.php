<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPaymentsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Supplier Payment Pilot Co', 'slug' => 'supplier-payment-pilot-co', 'invoice_prefix' => 'SPP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function payment(): SupplierPayment
    {
        $supplier = Supplier::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Supplier',
            'phone' => '01711000055',
            'is_active' => true,
        ]);
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Bank',
            'type' => 'bank',
            'opening_balance' => 10000,
        ]);

        return SupplierPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $supplier->getKey(),
            'account_id' => $account->getKey(),
            'amount' => 1500,
            'payment_date' => '2026-11-18',
            'method' => 'bank',
            'for_supplier_account' => true,
            'reference' => 'PILOT-SP-1',
            'note' => 'Pilot supplier payment note.',
        ]);
    }

    public function test_supplier_payments_list_uses_compact_rows_and_phone_cards(): void
    {
        $payment = $this->payment();

        $this->get('/admin/purchasing/supplier-payments')
            ->assertOk()
            ->assertSee($payment->payment_number)
            ->assertSee('Pilot Supplier')
            ->assertSee('zz-list-page')
            ->assertSee('zz-payment-card', false);
    }

    public function test_supplier_payment_view_create_and_edit_use_the_shared_cards(): void
    {
        $payment = $this->payment();

        $this->get('/admin/purchasing/supplier-payments/'.$payment->getKey())
            ->assertOk()
            ->assertSee('Payment details')
            ->assertSee('Pilot supplier payment note.')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/purchasing/supplier-payments/create')
            ->assertOk()
            ->assertSee('Payment')
            ->assertSee('Note')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/purchasing/supplier-payments/'.$payment->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_supplier_payment_trash_uses_the_shared_card_language(): void
    {
        $payment = $this->payment();
        $payment->delete();

        $this->get('/admin/purchasing/supplier-payments/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-payment-card', false)
            ->assertSee('Restore');
    }
}
