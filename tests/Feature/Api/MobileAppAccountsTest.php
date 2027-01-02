<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Expense;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The CEO's Accounts Center (owner 2026-12-26, docs/mobile-app/ACCOUNTS-PLAN.md):
 * /api/v1/app/office/accounts*. One company's banks / cash / mobile accounts and money from the
 * ERP's own sums, and the web Cash Book's three money actions with the account picked from a
 * list (no bank integration), each with the ERP permission of the record it makes.
 */
class MobileAppAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const CEO = [
        'ims.office.access', 'accounts.view', 'accounts.create', 'purchasing.view', 'purchasing.create',
        'fund_transfer.create', 'fund_transfer.approve', 'reports.view', 'reports.export',
        // Profit, stock value and net worth are cost figures (User::canSeeCostPrice()).
        'inventory.view_cost_price',
    ];

    private static int $prefix = 9400;

    private Company $company;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Trading');
        $this->headers = $this->bearer($this->tokenFor($this->staff([$this->company], self::CEO, 'ceo_accounts')));
    }

    public function test_it_needs_the_accounts_permission_and_an_open_company(): void
    {
        $id = $this->company->id;
        $cash = $this->in($this->company, fn (): Account => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]));

        // In the IMS Office but no accounts.view / finance.dashboard: every endpoint says no, the home card is not sent.
        $other = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access'], 'office_only')));
        $this->getJson("/api/v1/app/office/accounts?company_id={$id}", $other)->assertStatus(403)->assertJsonPath('error', 'no_permission');
        $this->getJson("/api/v1/app/office/accounts/{$id}/options", $other)->assertStatus(403);
        $this->getJson("/api/v1/app/office/accounts/{$id}/accounts/{$cash->id}", $other)->assertStatus(403);
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost", ['new_category' => 'Rent', 'amount' => 5, 'date' => now()->toDateString(), 'account_id' => $cash->id], $other)->assertStatus(403);
        $this->getJson('/api/v1/app/office/home', $other)->assertOk()->assertJsonPath('accounts', null);
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());

        // Another company's page, account or action is not found.
        $outside = $this->company('Outside Co');
        $theirs = $this->in($outside, fn (): Account => Account::query()->create(['name' => 'Their cash', 'type' => 'cash', 'opening_balance' => 500, 'is_active' => true]));
        $this->getJson("/api/v1/app/office/accounts?company_id={$outside->id}", $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/accounts/{$id}/accounts/{$theirs->id}", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost", ['new_category' => 'Rent', 'amount' => 5, 'date' => now()->toDateString(), 'account_id' => $theirs->id], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());

        // No company asked: the person's default company opens, with the companies they may open.
        $this->getJson('/api/v1/app/office/accounts', $this->headers)->assertOk()
            ->assertJsonPath('company_id', $id)
            ->assertJsonPath('companies.0.name', 'Tasneem Trading')
            ->assertJsonCount(1, 'companies');

        // A system account (stock, customer dues) is not one of the money accounts.
        $system = $this->in($this->company, fn (): Account => Account::query()->whereNotNull('system_key')->firstOrFail());
        $this->getJson("/api/v1/app/office/accounts/{$id}/accounts/{$system->id}", $this->headers)->assertStatus(404);
    }

    public function test_each_money_action_needs_the_permission_of_the_record_it_makes(): void
    {
        $id = $this->company->id;
        [$cash, $bank, $supplier] = $this->in($this->company, fn (): array => [
            Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 10000, 'is_active' => true]),
            Account::query()->create(['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => true]),
            Supplier::query()->create(['name' => 'Hengli', 'opening_balance' => 5000]),
        ]);
        $viewer = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'accounts.view'], 'accounts_viewer')));
        $today = now()->toDateString();

        $this->getJson("/api/v1/app/office/accounts/{$id}/options", $viewer)->assertOk()
            ->assertJsonPath('can', ['move' => false, 'pay_supplier' => false, 'cost' => false, 'money_in' => false, 'export' => false, 'cost_price' => false]);
        // Without "see cost price": no profit, stock value or net worth, as on the web (ProfitReport::canAccess()).
        $this->getJson("/api/v1/app/office/accounts?company_id={$id}", $viewer)->assertOk()
            ->assertJsonPath('profit', null)
            ->assertJsonPath('position.stock', null)
            ->assertJsonPath('position.net', null)
            ->assertJsonPath('position.payable', '5000.00');
        $this->postJson("/api/v1/app/office/accounts/{$id}/move", ['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 5, 'date' => $today], $viewer)->assertStatus(403);
        $this->postJson("/api/v1/app/office/accounts/{$id}/pay-supplier", ['supplier_id' => $supplier->id, 'amount' => 5, 'date' => $today, 'account_id' => $cash->id], $viewer)->assertStatus(403);
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost", ['new_category' => 'Rent', 'amount' => 5, 'date' => $today, 'account_id' => $cash->id], $viewer)->assertStatus(403);
        $this->get("/api/v1/app/office/accounts/{$id}/report/expenses", $viewer)->assertStatus(403);

        $this->assertSame(10000.0, (float) $cash->fresh()->current_balance);
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());
    }

    public function test_the_actions_pick_accounts_from_the_list_and_the_page_adds_them_up(): void
    {
        $id = $this->company->id;
        [$cash, $bank, $supplier] = $this->in($this->company, fn (): array => [
            Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 100000, 'is_active' => true]),
            Account::query()->create(['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => true]),
            Supplier::query()->create(['name' => 'Hengli', 'opening_balance' => 50000]),
        ]);
        $today = now()->toDateString();

        // The dropdowns: the money accounts, the suppliers owed, the cost heads.
        $options = $this->getJson("/api/v1/app/office/accounts/{$id}/options", $this->headers)->assertOk()
            ->assertJsonPath('can', ['move' => true, 'pay_supplier' => true, 'cost' => true, 'money_in' => false, 'export' => true, 'cost_price' => true])
            ->json();
        $this->assertEqualsCanonicalizing(['Cash box', 'DBBL'], array_column($options['accounts'], 'name'));
        $this->assertSame($supplier->id, $options['suppliers'][0]['id']);
        $this->assertSame($today, $options['today']);

        // The Cash Book's own checks: the same account twice, nothing, a day ahead, more than the account holds.
        $this->postJson("/api/v1/app/office/accounts/{$id}/move", ['from_account_id' => $cash->id, 'to_account_id' => $cash->id, 'amount' => 0, 'date' => now()->addDay()->toDateString()], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused')->assertJsonStructure(['errors' => ['to_account_id', 'amount', 'date']]);
        $this->postJson("/api/v1/app/office/accounts/{$id}/move", ['from_account_id' => $bank->id, 'to_account_id' => $cash->id, 'amount' => 5000, 'date' => $today], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->postJson("/api/v1/app/office/accounts/{$id}/move", ['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 60000, 'date' => $today, 'note' => 'Slip 12'], $this->headers)
            ->assertOk()->assertJsonPath('message', 'Money moved');
        $this->postJson("/api/v1/app/office/accounts/{$id}/pay-supplier", ['supplier_id' => $supplier->id, 'amount' => 20000, 'date' => $today, 'account_id' => $bank->id], $this->headers)
            ->assertOk()->assertJsonPath('message', 'Supplier payment recorded');
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost", ['new_category' => 'Truck fare', 'amount' => 1500, 'date' => $today, 'account_id' => $cash->id], $this->headers)
            ->assertOk()->assertJsonPath('message', 'Cost recorded');

        $this->assertSame(38500.0, (float) $cash->fresh()->current_balance);
        $this->assertSame(40000.0, (float) $bank->fresh()->current_balance);
        $this->assertSame(30000.0, (float) $supplier->fresh()->current_balance);

        // The page: the move is not money in or out; the supplier and the cost are money out.
        $page = $this->getJson("/api/v1/app/office/accounts?company_id={$id}&period=today", $this->headers)->assertOk()
            ->assertJsonPath('company_name', 'Tasneem Trading')
            ->assertJsonPath('period', 'today')
            ->assertJsonPath('money.total', '78500.00')
            ->assertJsonPath('money.cash', '38500.00')
            ->assertJsonPath('money.bank', '40000.00')
            ->assertJsonPath('money.in', '0.00')
            ->assertJsonPath('money.out', '21500.00')
            ->assertJsonPath('position.payable', '30000.00')
            ->assertJsonPath('attention.suppliers.count', 1)
            ->assertJsonPath('attention.suppliers.amount', '30000.00')
            ->assertJsonPath('costs.0.label', 'Truck fare')
            ->assertJsonPath('costs.0.amount', '1500.00')
            ->json();
        $this->assertSame(['Paid to suppliers', 'Costs'], array_column($page['kinds'], 'label'));
        $this->assertSame(['DBBL', 'Cash box'], array_column($page['accounts'], 'name'));
        $this->assertSame([], $page['attention']['below_zero']);

        // One account: the money at the start and the end, and its lines newest first, the move included.
        $this->getJson("/api/v1/app/office/accounts/{$id}/accounts/{$cash->id}?period=today", $this->headers)->assertOk()
            ->assertJsonPath('account.name', 'Cash box')
            ->assertJsonPath('account.type_label', 'Cash')
            ->assertJsonPath('opening', '100000.00')
            ->assertJsonPath('closing', '38500.00')
            ->assertJsonPath('in', '0.00')
            ->assertJsonPath('out', '61500.00')
            ->assertJsonPath('lines.0.label', 'Truck fare')
            ->assertJsonPath('lines.1.label', 'Moved to DBBL')
            ->assertJsonPath('more', 0);

        // The CEO home's Accounts card.
        $this->getJson('/api/v1/app/office/home?fresh=1', $this->headers)->assertOk()
            ->assertJsonPath('accounts.total', '78500.00')
            ->assertJsonPath('accounts.out_today', '21500.00')
            ->assertJsonPath('accounts.in_today', '0.00');
    }

    public function test_needs_a_look_shows_vouchers_waiting_and_an_account_below_nought(): void
    {
        $id = $this->company->id;
        $submitter = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $this->in($this->company, function () use ($submitter): void {
            $account = Account::query()->create(['name' => 'bKash', 'type' => 'mobile_banking', 'opening_balance' => 0, 'is_active' => true]);
            $account->forceFill(['current_balance' => -250])->saveQuietly();
            foreach ([[Voucher::STATUS_PENDING, 1200], [Voucher::STATUS_VERIFIED, 800], [Voucher::STATUS_APPROVED, 9999]] as $i => [$status, $amount]) {
                Voucher::query()->forceCreate([
                    'company_id' => $this->company->id,
                    'voucher_number' => 'V-'.$i,
                    'type' => 'debit',
                    'status' => $status,
                    'transaction_type' => 'business_expense',
                    'amount' => $amount,
                    'currency' => 'BDT',
                    'purpose' => 'Test',
                    'submitted_by' => $submitter->id,
                ]);
            }
        });

        $this->getJson("/api/v1/app/office/accounts?company_id={$id}", $this->headers)->assertOk()
            ->assertJsonPath('attention.vouchers.count', 2)
            ->assertJsonPath('attention.vouchers.amount', '2000.00')
            ->assertJsonPath('attention.vouchers.oldest_days', 0)
            ->assertJsonPath('attention.below_zero.0.name', 'bKash')
            ->assertJsonPath('attention.below_zero.0.balance', '-250.00');
    }

    public function test_calendar_days_and_the_report_files(): void
    {
        $id = $this->company->id;
        $this->in($this->company, fn () => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]));
        $from = now()->subDays(10)->toDateString();
        $to = now()->toDateString();

        $this->getJson("/api/v1/app/office/accounts?company_id={$id}&period=range&from={$from}&to={$to}", $this->headers)->assertOk()
            ->assertJsonPath('period', 'range')->assertJsonPath('from', $from)->assertJsonPath('to', $to);
        // Days the wrong way round are today.
        $this->getJson("/api/v1/app/office/accounts?company_id={$id}&period=range&from={$to}&to={$from}", $this->headers)->assertOk()
            ->assertJsonPath('period', 'today');

        $pdf = $this->get("/api/v1/app/office/accounts/{$id}/report/expenses?period=month", $this->headers)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $xlsx = $this->get("/api/v1/app/office/accounts/{$id}/report/supplier-dues?format=xlsx", $this->headers)->assertOk();
        $this->assertStringStartsWith('PK', (string) $xlsx->getContent());

        $this->get("/api/v1/app/office/accounts/{$id}/report/sales", $this->headers)->assertStatus(404);
    }

    // ---- helpers ---------------------------------------------------------

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>  $permissions
     */
    private function staff(array $companies, array $permissions, string $slug): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'AC'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
