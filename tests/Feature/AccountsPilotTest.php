<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Accounts Pilot Co', 'slug' => 'accounts-pilot-co', 'invoice_prefix' => 'APC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_accounts_list_uses_compact_rows_and_phone_cards(): void
    {
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Cash',
            'type' => 'cash',
            'opening_balance' => 1500,
        ]);

        $this->get('/admin/finance/accounts')
            ->assertOk()
            ->assertSee($account->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-account-card', false);
    }

    public function test_account_create_edit_and_view_use_the_shared_cards(): void
    {
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Bank',
            'type' => 'bank',
            'opening_balance' => 2500,
        ]);

        TransactionLedger::query()->create([
            'company_id' => $this->company->getKey(),
            'account_id' => $account->getKey(),
            'type' => 'income',
            'direction' => 'in',
            'amount' => 500,
            'transaction_date' => now()->toDateString(),
            'note' => 'Pilot income',
        ]);

        $this->get('/admin/finance/accounts/create')
            ->assertOk()
            ->assertSee('Account')
            ->assertSee('Balance')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/finance/accounts/'.$account->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/finance/accounts/'.$account->getKey())
            ->assertOk()
            ->assertSee('View '.$account->name)
            ->assertSee('Current balance')
            ->assertSee('Opening balance')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);
    }
}
