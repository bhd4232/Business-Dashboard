<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionLedgersPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Ledger Pilot Co', 'slug' => 'ledger-pilot-co', 'invoice_prefix' => 'LPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function ledger(): TransactionLedger
    {
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Cash',
            'type' => 'cash',
            'opening_balance' => 5000,
        ]);

        return TransactionLedger::query()->create([
            'company_id' => $this->company->getKey(),
            'account_id' => $account->getKey(),
            'type' => 'customer_payment',
            'direction' => 'in',
            'amount' => 4500,
            'transaction_date' => '2026-11-16',
            'note' => 'Pilot order payment',
        ]);
    }

    public function test_transaction_ledgers_list_uses_flat_rows_and_phone_cards(): void
    {
        $ledger = $this->ledger();

        $this->get('/admin/finance/transaction-ledgers')
            ->assertOk()
            ->assertSee('Customer Payment')
            ->assertSee('Pilot Cash')
            ->assertSee('zz-list-page')
            ->assertSee('zz-ledger-card', false);
    }

    public function test_transaction_ledger_view_uses_the_shared_identity_and_facts(): void
    {
        $ledger = $this->ledger();

        $this->get('/admin/finance/transaction-ledgers/'.$ledger->getKey())
            ->assertOk()
            ->assertSee('View Customer Payment')
            ->assertSee('Transaction details')
            ->assertSee('Pilot order payment')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);
    }
}
