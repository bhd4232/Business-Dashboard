<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InvestorPortalAccount;
use App\Models\Investor;
use App\Models\MobileAppToken;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use App\Services\TradePortalHome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase M1 of the app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md):
 * a Trade-only user signs in to the app and lands on the Manager portal
 * ("portal": "manager"), reaches only office/trade/*, and the Manager Home
 * gives what the web Trade Home gives. Everyone else signs in as before.
 */
class MobileAppManagerPortalTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const PHONE = '01711000888';

    /** Every Trade Portal permission (User::PERMISSIONS "trade.*"). */
    private const ALL_TRADE = [
        'trade.access', 'trade.profile.manage', 'trade.sales', 'trade.purchases', 'trade.stock', 'trade.dues',
        'trade.import', 'trade.cashbook', 'trade.lc', 'trade.reports', 'trade.landed_cost', 'trade.money_accounts',
    ];

    private static int $prefix = 7100;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- Sign-in -------------------------------------------------------

    public function test_a_trade_only_user_signs_in_to_the_manager_portal_with_their_trade_companies(): void
    {
        $trade = $this->company('Tasneem Machinery', tradePortal: true);
        $plain = $this->company('No Portal Co');
        $manager = $this->tradeUser([$trade, $plain]);

        $response = $this->postJson('/api/v1/app/auth/login', ['login' => $manager->email, 'password' => self::PASSWORD, 'device_name' => 'Pixel'])
            ->assertOk()
            ->assertJsonPath('user.role', 'office')
            ->assertJsonPath('user.portal', 'manager')
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonCount(1, 'user.companies')
            ->assertJsonPath('user.companies.0.id', $trade->id);

        $this->getJson('/api/v1/app/me', $this->bearer((string) $response->json('token')))
            ->assertOk()
            ->assertJsonPath('user.portal', 'manager')
            ->assertJsonPath('user.companies.0.id', $trade->id);
    }

    public function test_a_trade_only_user_without_a_trade_portal_company_or_without_trade_access_cannot_sign_in(): void
    {
        $plain = $this->company('No Portal Co');
        $noCompany = $this->tradeUser([$plain]);

        $this->postJson('/api/v1/app/auth/login', ['login' => $noCompany->email, 'password' => self::PASSWORD])
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_office_access');

        $trade = $this->company('Tasneem', tradePortal: true);
        $noAccess = $this->tradeUser([$trade], ['trade.sales', 'trade.dues'], 'trade_no_access');

        $this->postJson('/api/v1/app/auth/login', ['login' => $noAccess->email, 'password' => self::PASSWORD])
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_office_access');
    }

    public function test_super_admin_ordinary_staff_and_investors_sign_in_exactly_as_before(): void
    {
        $company = $this->company('Alpha', tradePortal: true, attributes: ['ims_enabled' => true, 'ims_domain' => 'ims-alpha.test']);
        $owner = $this->staffOf($company, 'super_admin');
        $staff = $this->staffOf($company, 'sales_staff');

        $this->postJson('/api/v1/app/auth/login', ['login' => $owner->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.portal', 'owner')
            ->assertJsonPath('user.is_owner', true)
            ->assertJsonPath('user.erp_role', 'super_admin')
            ->assertJsonPath('user.has_ims_access', true)
            ->assertJsonPath('user.companies.0.id', $company->id);

        $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.portal', 'staff')
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonPath('user.erp_role', 'sales_staff')
            ->assertJsonPath('user.companies.0.id', $company->id);

        // A role with trade.* AND other permissions is ordinary staff, not a manager.
        $mixed = $this->tradeUser([$company], ['trade.access', 'trade.sales', 'sales.view'], 'mixed_role');
        $this->postJson('/api/v1/app/auth/login', ['login' => $mixed->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.portal', 'staff');

        $account = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-beta.test']));
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.role', 'investor')
            ->assertJsonPath('user.id', $account->id)
            ->assertJsonMissingPath('user.portal');
    }

    public function test_every_existing_office_endpoint_refuses_a_trade_only_user(): void
    {
        $trade = $this->company('Tasneem', tradePortal: true, attributes: ['ims_enabled' => true, 'ims_domain' => 'ims-tasneem.test']);
        $manager = $this->tradeUser([$trade]);
        $headers = $this->bearer($this->tokenFor($manager));

        foreach ([
            '/api/v1/app/office/home',
            '/api/v1/app/office/investment',
            '/api/v1/app/office/todo',
            '/api/v1/app/office/notifications',
            '/api/v1/app/office/orders',
            '/api/v1/app/office/inventory/stock',
            '/api/v1/app/office/reports/sales',
            '/api/v1/app/office/warehouse/home',
            // These two check trade.lc themselves: the Manager guard must still refuse them.
            '/api/v1/app/office/warehouse/lc-files',
            "/api/v1/app/office/warehouse/lc-files/{$trade->id}/1",
        ] as $url) {
            $this->getJson($url, $headers)->assertStatus(403)->assertJsonPath('error', 'manager_portal_only');
        }

        $this->postJson("/api/v1/app/office/orders/{$trade->id}", [], $headers)->assertStatus(403);

        // What the Manager portal needs still answers.
        $this->getJson('/api/v1/app/me', $headers)->assertOk();
        $this->getJson('/api/v1/app/profile', $headers)->assertOk();
        $this->getJson('/api/v1/app/office/trade/home', $headers)->assertOk();
    }

    // ---- Manager Home --------------------------------------------------

    public function test_manager_home_gives_what_the_web_trade_home_gives_for_the_chosen_company(): void
    {
        $first = $this->company('Tasneem', tradePortal: true);
        $second = $this->company('Zeta Trade', tradePortal: true);
        $outside = $this->company('Outside', tradePortal: true);
        $manager = $this->tradeUser([$first, $second]);

        $this->seedTrade($first, 'Rahim Knit', 600000, 'LC-167');
        $this->seedTrade($second, 'Karim Textile', 250000, 'LC-200');
        $this->seedTrade($outside, 'Stranger', 999, 'LC-999');

        $expected = app(CompanyContext::class)->within($first, fn (): array => [
            'sales' => app(TradePortalHome::class)->todaySales(),
            'dues' => app(TradePortalHome::class)->dues(),
            'low' => app(TradePortalHome::class)->lowStock(),
            'lcs' => app(TradePortalHome::class)->openLcs(),
            'money' => app(TradePortalHome::class)->money(),
        ]);

        $headers = $this->bearer($this->tokenFor($manager));

        // No company named: the person's default company (the first one attached).
        $home = $this->getJson('/api/v1/app/office/trade/home', $headers)
            ->assertOk()
            ->assertJsonPath('company_id', $first->id)
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonCount(2, 'companies')
            ->assertJsonPath('name', $manager->name)
            ->assertJsonPath('quick', ['new_challan', 'receive_money', 'goods_in', 'new_item'])
            ->assertJsonPath('can.cashbook', true)
            ->assertJsonPath('money_shown', true)
            ->assertJsonPath('sales.count', $expected['sales']['count'])
            ->assertJsonPath('dues.count', $expected['dues']['count'])
            ->assertJsonPath('dues.total', number_format($expected['dues']['total'], 2, '.', ''))
            ->assertJsonPath('dues.customers.0.name', 'Rahim Knit')
            ->assertJsonPath('low_stock.count', $expected['low']['count'])
            ->assertJsonPath('open_lcs', $expected['lcs'])
            ->assertJsonPath('money.accounts', $expected['money']['accounts'])
            ->assertJsonPath('money.total', number_format($expected['money']['cash'] + $expected['money']['bank'], 2, '.', ''));

        $this->assertNotContains('Karim Textile', array_column($home->json('dues.customers'), 'name'));
        $this->assertSame('LC-167', $home->json('open_lcs.files.0.lc'));

        // The company tab: the second company's own figures.
        $this->getJson("/api/v1/app/office/trade/home?company={$second->id}", $headers)
            ->assertOk()
            ->assertJsonPath('company_id', $second->id)
            ->assertJsonPath('dues.customers.0.name', 'Karim Textile')
            ->assertJsonPath('open_lcs.files.0.lc', 'LC-200');

        // A company outside the person's Trade companies.
        $this->getJson("/api/v1/app/office/trade/home?company={$outside->id}", $headers)
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');
    }

    public function test_manager_home_follows_the_web_permissions(): void
    {
        $company = $this->company('Tasneem', tradePortal: true, attributes: ['ims_enabled' => true, 'ims_domain' => 'ims-t.test']);

        // Only Trade Home and challans: no cash card, one quick job.
        $clerk = $this->tradeUser([$company], ['trade.access', 'trade.sales'], 'trade_clerk');
        $this->getJson('/api/v1/app/office/trade/home', $this->bearer($this->tokenFor($clerk)))
            ->assertOk()
            ->assertJsonPath('quick', ['new_challan'])
            ->assertJsonPath('can.cashbook', false)
            ->assertJsonPath('money_shown', false)
            ->assertJsonPath('money', null);

        // Ordinary staff without trade.access: 403.
        $sales = $this->staffOf($company, 'sales_staff');
        $this->getJson('/api/v1/app/office/trade/home', $this->bearer($this->tokenFor($sales)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // A Super Admin opens every Trade Portal company, as on the web.
        $owner = $this->staffOf($company, 'super_admin');
        $this->getJson('/api/v1/app/office/trade/home', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('company_id', $company->id);

        // An investor token is for the other side.
        $account = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-b.test']));
        $this->getJson('/api/v1/app/office/trade/home', $this->bearer($this->tokenFor($account)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'wrong_side');
    }

    // ---- Helpers -------------------------------------------------------

    private function seedTrade(Company $company, string $customer, int $due, string $lc): void
    {
        app(CompanyContext::class)->within($company, function () use ($company, $customer, $due, $lc): void {
            Customer::query()->create(['name' => $customer, 'opening_balance' => $due, 'current_balance' => $due]);
            $supplier = Supplier::query()->create(['name' => 'Hengli Machinery']);
            Purchase::query()->create(['supplier_id' => $supplier->getKey(), 'purchase_date' => now()->toDateString(), 'lc_number' => $lc, 'lc_date' => now()->toDateString(), 'status' => 'draft']);
            Account::query()->create(['company_id' => $company->id, 'name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 15000, 'current_balance' => 15000, 'is_active' => true]);
        });
    }

    /**
     * @param  list<Company>  $companies  the first is the default company
     * @param  list<string>|null  $permissions  null = every trade.* permission
     */
    private function tradeUser(array $companies, ?array $permissions = null, string $slug = 'trade_manager_test'): User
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

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function company(string $name, bool $tradePortal = false, array $attributes = []): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'MG'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'trade_portal_enabled' => $tradePortal,
            ...$attributes,
        ]);
    }

    private function investorAccount(Company $company): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => self::PHONE]);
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
