<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use App\Services\TradeCashBookService;
use App\Services\TradeReportService;
use App\Support\TradeReportFormat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase M4 of the app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3
 * Cash and bank accounts, Cash book, Balance sheet, Reports): the web Trade pages'
 * lists, windows and files through /api/v1/app/office/trade/*, with the web's
 * "trade.*" permissions and the same services (TradeMoneyAccountService,
 * TradeCashBookService, TradeReportService, TradeReportFileService).
 */
class MobileAppManagerMoneyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const ALL_TRADE = [
        'trade.access', 'trade.profile.manage', 'trade.sales', 'trade.purchases', 'trade.stock', 'trade.dues',
        'trade.import', 'trade.cashbook', 'trade.lc', 'trade.reports', 'trade.landed_cost', 'trade.money_accounts',
    ];

    private static int $prefix = 7700;

    private Company $company;

    private User $manager;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Machinery', tradePortal: true);
        $this->manager = $this->tradeUser([$this->company]);
        $this->headers = $this->bearer($this->tokenFor($this->manager));
    }

    // ---- Permissions and companies --------------------------------------

    public function test_each_page_needs_its_trade_permission_and_a_trade_company(): void
    {
        $id = $this->company->id;
        $cash = $this->in($this->company, fn (): Account => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]));

        // Trade Home only: every M4 endpoint says no, and nothing is written.
        $clerk = $this->tradeUser([$this->company], ['trade.access'], 'trade_home_only_m4');
        $clerkHeaders = $this->bearer($this->tokenFor($clerk));

        foreach ([
            '/api/v1/app/office/trade/accounts',
            '/api/v1/app/office/trade/cash-book',
            '/api/v1/app/office/trade/balance-sheet',
            '/api/v1/app/office/trade/reports',
            '/api/v1/app/office/trade/reports/daily_sales',
            "/api/v1/app/office/trade/reports/{$id}/daily_sales/pdf",
            "/api/v1/app/office/trade/reports/{$id}/daily_sales/xlsx",
        ] as $url) {
            $this->getJson($url, $clerkHeaders)->assertStatus(403)->assertJsonPath('error', 'no_permission');
        }

        foreach ([
            "/api/v1/app/office/trade/accounts/{$id}" => ['name' => 'Sneaky', 'type' => 'cash', 'opening_balance' => 5],
            "/api/v1/app/office/trade/accounts/{$id}/{$cash->id}/update" => ['name' => 'Renamed', 'opening_balance' => 1],
            "/api/v1/app/office/trade/cash-book/{$id}/move-money" => ['from_account_id' => $cash->id, 'to_account_id' => $cash->id, 'amount' => 1, 'date' => now()->toDateString()],
            "/api/v1/app/office/trade/cash-book/{$id}/pay-supplier" => ['supplier_id' => 1, 'amount' => 1, 'date' => now()->toDateString(), 'account_id' => $cash->id],
            "/api/v1/app/office/trade/cash-book/{$id}/cost" => ['new_category' => 'Rent', 'amount' => 1, 'date' => now()->toDateString(), 'account_id' => $cash->id],
        ] as $url => $body) {
            $this->postJson($url, $body, $clerkHeaders)->assertStatus(403);
        }
        $this->assertSame('Cash box', $cash->fresh()->name);
        $this->assertSame(1, Account::query()->withoutGlobalScopes()->whereNull('system_key')->count());
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());

        // Each permission opens only its own page, as on the web: the cash book and the
        // balance sheet need "trade.cashbook", the accounts "trade.money_accounts".
        $bookkeeper = $this->tradeUser([$this->company], ['trade.access', 'trade.cashbook'], 'trade_book_m4');
        $bookHeaders = $this->bearer($this->tokenFor($bookkeeper));
        $this->getJson('/api/v1/app/office/trade/cash-book', $bookHeaders)->assertOk()->assertJsonPath('can_accounts', false)->assertJsonPath('can_receive_money', false);
        $this->getJson('/api/v1/app/office/trade/balance-sheet', $bookHeaders)->assertOk();
        $this->getJson('/api/v1/app/office/trade/accounts', $bookHeaders)->assertStatus(403);
        $this->getJson('/api/v1/app/office/trade/reports', $bookHeaders)->assertStatus(403);

        $accountant = $this->tradeUser([$this->company], ['trade.access', 'trade.money_accounts'], 'trade_accounts_m4');
        $accountantHeaders = $this->bearer($this->tokenFor($accountant));
        $this->getJson('/api/v1/app/office/trade/accounts', $accountantHeaders)->assertOk()->assertJsonPath('can_cash_book', false);
        $this->getJson('/api/v1/app/office/trade/cash-book', $accountantHeaders)->assertStatus(403);
        $this->getJson('/api/v1/app/office/trade/balance-sheet', $accountantHeaders)->assertStatus(403);

        $reader = $this->tradeUser([$this->company], ['trade.access', 'trade.reports'], 'trade_reports_m4');
        $readerHeaders = $this->bearer($this->tokenFor($reader));
        $this->getJson('/api/v1/app/office/trade/reports', $readerHeaders)->assertOk()->assertJsonCount(9, 'reports');
        $this->getJson('/api/v1/app/office/trade/cash-book', $readerHeaders)->assertStatus(403);

        // A company outside the person's Trade Portal companies, and another company's account.
        $outside = $this->company('Outside', tradePortal: true);
        $theirs = $this->in($outside, fn (): Account => Account::query()->create(['name' => 'Their cash', 'type' => 'cash', 'opening_balance' => 500, 'is_active' => true]));
        $this->getJson("/api/v1/app/office/trade/accounts?company={$outside->id}", $this->headers)->assertStatus(404)->assertJsonPath('error', 'not_found');
        $this->getJson("/api/v1/app/office/trade/cash-book?company={$outside->id}", $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/reports/{$outside->id}/daily_sales/pdf", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/accounts/{$id}/{$theirs->id}/update", ['name' => 'Mine now', 'opening_balance' => 0], $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/cash-book/{$outside->id}/cost", ['new_category' => 'Rent', 'amount' => 1, 'date' => now()->toDateString(), 'account_id' => $theirs->id], $this->headers)->assertStatus(404);
        // Their account is not one of ours: the book refuses it with the web's words.
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/cost", ['new_category' => 'Rent', 'amount' => 1, 'date' => now()->toDateString(), 'account_id' => $theirs->id], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame('Their cash', $theirs->fresh()->name);
        $this->assertSame(0, Expense::query()->withoutGlobalScopes()->count());
        $this->getJson('/api/v1/app/office/trade/accounts', $this->headers)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.name', 'Cash box');

        // Ordinary staff without trade.access, and an investor token.
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true, 'password' => self::PASSWORD]);
        $staff->companies()->sync([$this->company->id => ['role' => 'sales_staff', 'is_default' => true]]);
        $this->getJson('/api/v1/app/office/trade/cash-book', $this->bearer($this->tokenFor($staff->fresh())))->assertStatus(403);

        $investor = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-m4.test']));
        $this->getJson('/api/v1/app/office/trade/reports', $this->bearer($this->tokenFor($investor)))->assertStatus(403)->assertJsonPath('error', 'wrong_side');
    }

    // ---- Cash and bank accounts -----------------------------------------------

    public function test_accounts_are_added_and_edited_like_the_web(): void
    {
        $id = $this->company->id;

        // The web form's checks: a name, a manual kind, the opening money.
        $this->postJson("/api/v1/app/office/trade/accounts/{$id}", ['name' => '', 'type' => 'inventory', 'opening_balance' => 'x'], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused')->assertJsonStructure(['errors' => ['name', 'type', 'opening_balance']]);

        $made = $this->postJson("/api/v1/app/office/trade/accounts/{$id}", ['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 100000], $this->headers)
            ->assertCreated()
            ->assertJsonPath('account.name', 'Cash box')
            ->assertJsonPath('account.type', 'cash')
            ->assertJsonPath('account.balance', '100000.00')
            ->assertJsonPath('account.is_active', true)
            ->json('account');

        $account = $this->in($this->company, fn (): Account => Account::query()->findOrFail($made['id']));
        $this->assertNull($account->system_key);
        $this->assertSame((int) $this->company->id, (int) $account->company_id);

        // Edit: the name, the opening money and "in use"; the kind stays (locked on the web).
        $this->postJson("/api/v1/app/office/trade/accounts/{$id}/{$account->id}/update", ['name' => 'Main cash', 'type' => 'bank', 'opening_balance' => 90000, 'is_active' => false], $this->headers)
            ->assertOk()
            ->assertJsonPath('account.name', 'Main cash')
            ->assertJsonPath('account.type', 'cash')
            ->assertJsonPath('account.balance', '90000.00')
            ->assertJsonPath('account.is_active', false);

        // A system account (stock value, buyers' dues…) is never listed or edited here.
        $system = $this->in($this->company, fn (): ?Account => Account::query()->whereNotNull('system_key')->first());
        if ($system) {
            $this->postJson("/api/v1/app/office/trade/accounts/{$id}/{$system->id}/update", ['name' => 'Hacked', 'opening_balance' => 0], $this->headers)->assertStatus(404);
        }

        $list = $this->getJson('/api/v1/app/office/trade/accounts', $this->headers)->assertOk()
            ->assertJsonPath('company_id', $this->company->id)
            ->assertJsonPath('can_cash_book', true)
            ->assertJsonCount(3, 'types')
            ->json('rows');
        $this->assertSame(['Main cash'], array_column($list, 'name'));
    }

    // ---- Cash book ----------------------------------------------------------------

    public function test_the_cash_book_shows_the_web_book_and_records_its_three_windows(): void
    {
        $id = $this->company->id;
        $today = now()->toDateString();

        // No account yet: the web's "add your accounts first" state.
        $this->getJson('/api/v1/app/office/trade/cash-book', $this->headers)->assertOk()
            ->assertJsonPath('has_accounts', false)->assertJsonPath('day', null)->assertJsonPath('can_accounts', true)->assertJsonPath('can_receive_money', true);

        [$cash, $bank, $supplier] = $this->in($this->company, fn (): array => [
            Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 100000, 'is_active' => true]),
            Account::query()->create(['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => true]),
            Supplier::query()->create(['name' => 'Hengli', 'opening_balance' => 50000]),
        ]);

        $form = $this->getJson('/api/v1/app/office/trade/cash-book', $this->headers)->assertOk()
            ->assertJsonPath('mode', 'day')->assertJsonPath('date', $today)->assertJsonPath('at_today', true)->assertJsonPath('next', null)
            ->assertJsonPath('prev', now()->subDay()->toDateString())
            ->assertJsonCount(2, 'accounts')
            ->assertJsonPath('suppliers.0.id', $supplier->id)
            ->json();
        $this->assertStringContainsString('Hengli', $form['suppliers'][0]['label']);

        // The windows' checks: two different accounts, an amount, no day after today.
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/move-money", ['from_account_id' => $cash->id, 'to_account_id' => $cash->id, 'amount' => 0, 'date' => now()->addDay()->toDateString()], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused')->assertJsonStructure(['errors' => ['to_account_id', 'amount', 'date']]);
        // The ERP's own rule: no account below zero.
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/move-money", ['from_account_id' => $bank->id, 'to_account_id' => $cash->id, 'amount' => 5000, 'date' => $today], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/move-money", ['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 60000, 'date' => $today, 'note' => 'Slip 12'], $this->headers)
            ->assertOk()->assertJsonPath('message', __('Money moved'));
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/pay-supplier", ['supplier_id' => $supplier->id, 'amount' => 20000, 'date' => $today, 'account_id' => $bank->id], $this->headers)
            ->assertOk()->assertJsonPath('message', __('Supplier payment recorded'));
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/cost", ['amount' => 1500, 'date' => $today, 'account_id' => $cash->id], $this->headers)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['new_category']]);
        $this->postJson("/api/v1/app/office/trade/cash-book/{$id}/cost", ['new_category' => 'Truck fare', 'amount' => 1500, 'date' => $today, 'account_id' => $cash->id], $this->headers)
            ->assertOk()->assertJsonPath('message', __('Cost recorded'));

        // Same money as the web test of these windows.
        $this->assertSame(38500.0, (float) $cash->fresh()->current_balance);
        $this->assertSame(40000.0, (float) $bank->fresh()->current_balance);
        $this->assertSame(30000.0, (float) $supplier->fresh()->current_balance);

        // The day equals TradeCashBookService::day(), as the web page shows it.
        $book = $this->in($this->company, fn (): array => app(TradeCashBookService::class)->day(CarbonImmutable::today()));
        $day = $this->getJson('/api/v1/app/office/trade/cash-book', $this->headers)->assertOk()->json('day');
        $this->assertSame(number_format($book['opening'], 2, '.', ''), $day['opening']);
        $this->assertSame(number_format($book['closing'], 2, '.', ''), $day['closing']);
        $this->assertSame(number_format($book['in'], 2, '.', ''), $day['in']);
        $this->assertSame(number_format($book['out'], 2, '.', ''), $day['out']);
        $this->assertSame(array_column($book['lines'], 'label'), array_column($day['lines'], 'label'));
        $this->assertContains('Truck fare', array_column($day['lines'], 'label'));
        $this->assertSame(['Cash box', 'DBBL'], array_column($day['accounts'], 'name'));
        $this->assertSame('38500.00', $day['accounts'][0]['balance']);

        // The month, and its cost kinds; never past today.
        $month = $this->getJson('/api/v1/app/office/trade/cash-book?mode=month&date='.now()->addYear()->toDateString(), $this->headers)->assertOk()
            ->assertJsonPath('mode', 'month')->assertJsonPath('date', $today)->assertJsonPath('at_today', true)->assertJsonPath('day', null)
            ->json('month');
        $this->assertSame([['name' => 'Truck fare', 'amount' => '1500.00']], $month['costs']);
        $this->assertSame($today, $month['days'][0]['date']);
        $this->assertContains('cost', array_column($month['kinds'], 'key'));
    }

    // ---- Balance sheet --------------------------------------------------------------

    public function test_the_balance_sheet_equals_the_web_sheet(): void
    {
        $this->in($this->company, function (): void {
            Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 85000, 'is_active' => true]);
            Account::query()->create(['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => 1915000, 'is_active' => true]);
            Supplier::query()->create(['name' => 'Hengli', 'opening_balance' => 300000]);
        });

        $sheet = $this->in($this->company, fn (): array => app(TradeCashBookService::class)->balanceSheet());
        $response = $this->getJson('/api/v1/app/office/trade/balance-sheet', $this->headers)->assertOk()->json();

        foreach ($sheet as $key => $value) {
            $this->assertSame(number_format($value, 2, '.', ''), $response[$key], $key);
        }
        $this->assertSame('85000.00', $response['cash']);
        $this->assertSame('1700000.00', $response['net']);
        $this->assertNotEmpty($response['note']);
    }

    // ---- Reports -----------------------------------------------------------------------

    public function test_every_report_opens_on_screen_and_downloads_as_pdf_and_excel(): void
    {
        $id = $this->company->id;
        $this->in($this->company, fn () => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]));

        $list = $this->getJson('/api/v1/app/office/trade/reports', $this->headers)->assertOk()->json('reports');
        $this->assertSame(array_keys(TradeReportService::REPORTS), array_column($list, 'key'));

        foreach (TradeReportService::REPORTS as $key => [$title, $kind]) {
            $shown = $this->getJson("/api/v1/app/office/trade/reports/{$key}", $this->headers)->assertOk()
                ->assertJsonPath('key', $key)->assertJsonPath('kind', $kind)->json();
            $built = $this->in($this->company, fn (): array => app(TradeReportService::class)->build($key, $shown['from'], $shown['to']));
            $this->assertSame($built['period'], $shown['period'], $key);
            $this->assertSame(array_column($built['columns'], 'label'), array_column($shown['columns'], 'label'), $key);
            $this->assertCount(count($built['rows']), $shown['rows'], $key);

            $pdf = $this->get("/api/v1/app/office/trade/reports/{$id}/{$key}/pdf", $this->headers);
            $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) $pdf->getContent(), $key);
            $this->assertStringContainsString('attachment;', (string) $pdf->headers->get('content-disposition'));

            $this->get("/api/v1/app/office/trade/reports/{$id}/{$key}/xlsx", $this->headers)->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }

        // Cells are written as the web writes them, and a period can be picked.
        $cash = $this->getJson('/api/v1/app/office/trade/reports/cash_bank?from=2026-01-01&to=2026-01-31', $this->headers)->assertOk()
            ->assertJsonPath('from', '2026-01-01')->assertJsonPath('to', '2026-01-31')->json();
        $built = $this->in($this->company, fn (): array => app(TradeReportService::class)->build('cash_bank', '2026-01-01', '2026-01-31'));
        $this->assertSame($built['period'], $cash['period']);
        $this->assertSame(
            array_map(fn (array $row): array => array_map(fn (array $column): string => TradeReportFormat::text($row[$column['key']] ?? null, $column['type']), $built['columns']), $built['rows']),
            $cash['rows'],
        );
        // A month report takes any day of its month.
        $this->getJson('/api/v1/app/office/trade/reports/monthly_sales?from=2026-03-17', $this->headers)->assertOk()->assertJsonPath('from', '2026-03-01')->assertJsonPath('to', '2026-03-31');

        $this->getJson('/api/v1/app/office/trade/reports/no_such_report', $this->headers)->assertStatus(404);
        $this->get("/api/v1/app/office/trade/reports/{$id}/no_such_report/pdf", $this->headers)->assertStatus(404);
    }

    // ---- helpers ------------------------------------------------------------------------

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>|null  $permissions
     */
    private function tradeUser(array $companies, ?array $permissions = null, string $slug = 'trade_manager_m4'): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions ?? self::ALL_TRADE, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function company(string $name, bool $tradePortal = false, array $attributes = []): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'MM'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'trade_portal_enabled' => $tradePortal,
            ...$attributes,
        ]);
    }

    private function investorAccount(Company $company): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000778']);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        return $account;
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
