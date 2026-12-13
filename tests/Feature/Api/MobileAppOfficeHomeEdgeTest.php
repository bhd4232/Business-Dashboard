<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Edge cases for O1 CEO home, O2 Investment Center, and O7 to-do list:
 * currency separation, company access boundaries, cross-company to-do
 * aggregation, and investor token refusal.
 */
class MobileAppOfficeHomeEdgeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 8100;

    private static int $phone = 3000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_two_currencies_stay_separate_and_are_never_added_together(): void
    {
        $bdtCompany = $this->company('Dhaka Co', 'BDT');
        $usdCompany = $this->company('Global Co', 'USD');

        $this->activeInvestment($bdtCompany, 100000);
        $this->activeInvestment($usdCompany, 5000);

        $manager = $this->staffOf([$bdtCompany, $usdCompany], 'manager');
        $headers = $this->bearer($this->tokenFor($manager));

        // O1 Home picks BDT as main currency and never mixes USD into it.
        $this->getJson('/api/v1/app/office/home', $headers)
            ->assertOk()
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonPath('investment_pool', '100000.00')
            ->assertJsonPath('companies', 2);

        // O2 Investment Center lists BDT and USD totals separately.
        $totals = collect($this->getJson('/api/v1/app/office/investment', $headers)->assertOk()->json('totals'))
            ->keyBy('currency');

        $this->assertSame(['BDT', 'USD'], $totals->keys()->sort()->values()->all());
        $this->assertSame('100000.00', $totals['BDT']['capital_at_work']);
        $this->assertSame('5000.00', $totals['USD']['capital_at_work']);
    }

    public function test_unauthorized_company_money_and_todos_are_excluded(): void
    {
        $allowed = $this->company('Allowed Co', 'BDT');
        $forbidden = $this->company('Forbidden Co', 'BDT');

        $this->activeInvestment($allowed, 75000);
        $this->activeInvestment($forbidden, 999999);
        $this->pendingInvestment($forbidden, 50000);
        $this->pendingKycInvestor($forbidden);

        $manager = $this->staffOf([$allowed], 'manager');
        $headers = $this->bearer($this->tokenFor($manager));

        $this->getJson('/api/v1/app/office/home', $headers)
            ->assertOk()
            ->assertJsonPath('investment_pool', '75000.00')
            ->assertJsonPath('office_pending', 0)
            ->assertJsonPath('companies', 1);

        $investment = $this->getJson('/api/v1/app/office/investment', $headers)->assertOk();
        $this->assertSame([$allowed->id], array_column($investment->json('companies'), 'id'));
        $this->assertSame('75000.00', $investment->json('totals.0.capital_at_work'));

        $this->getJson('/api/v1/app/office/todo', $headers)
            ->assertOk()
            ->assertJsonPath('items', []);
    }

    public function test_same_todo_key_across_two_companies_sums_counts(): void
    {
        $alpha = $this->company('Alpha Co', 'BDT');
        $beta = $this->company('Beta Co', 'BDT');

        $this->pendingInvestment($alpha, 10000);
        $this->pendingInvestment($beta, 20000);
        $this->pendingInvestment($beta, 30000);

        $this->pendingKycInvestor($alpha);
        $this->pendingKycInvestor($beta);

        $manager = $this->staffOf([$alpha, $beta], 'manager');
        $headers = $this->bearer($this->tokenFor($manager));

        $todo = collect($this->getJson('/api/v1/app/office/todo', $headers)->assertOk()->json('items'))
            ->keyBy('key');

        $this->assertTrue($todo->has('pending_money'), 'Expected pending_money to-do item');
        $this->assertSame(3, $todo['pending_money']['count']);

        $this->assertTrue($todo->has('kyc'), 'Expected kyc to-do item');
        $this->assertSame(2, $todo['kyc']['count']);

        $home = $this->getJson('/api/v1/app/office/home', $headers)->assertOk();
        $this->assertSame($todo->sum('count'), $home->json('office_pending'));
    }

    public function test_investor_token_is_refused_on_office_home_investment_and_todo(): void
    {
        $company = $this->company('Portal Co', 'BDT');
        $account = app(InvestorPortalAccountService::class)->ensureAccount($this->investor($company, 'Rahim'));
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        $headers = $this->bearer($this->tokenFor($account));

        foreach (['/api/v1/app/office/home', '/api/v1/app/office/investment', '/api/v1/app/office/todo'] as $uri) {
            $this->assertContains($this->getJson($uri, $headers)->status(), [401, 403], "Investor token must be refused on {$uri}");
            $this->assertSame(401, $this->getJson($uri)->status(), "Missing token must get 401 on {$uri}");
        }
    }

    public function test_office_home_caches_per_user_and_bypasses_with_fresh_flag(): void
    {
        config()->set('ims.mobile_home_cache_seconds_in_tests', 20);

        $alpha = $this->company('Cache Alpha', 'BDT');
        $beta = $this->company('Cache Beta', 'BDT');

        $this->activeInvestment($alpha, 100000);
        $this->activeInvestment($beta, 250000);

        $userA = $this->staffOf([$alpha], 'manager');
        $userB = $this->staffOf([$beta], 'manager');
        $headersA = $this->bearer($this->tokenFor($userA));
        $headersB = $this->bearer($this->tokenFor($userB));

        // First call populates user A's cache.
        $this->getJson('/api/v1/app/office/home', $headersA)
            ->assertOk()
            ->assertJsonPath('investment_pool', '100000.00');

        // User B gets their own isolated cached payload, never User A's.
        $this->getJson('/api/v1/app/office/home', $headersB)
            ->assertOk()
            ->assertJsonPath('investment_pool', '250000.00');

        // Mutate Alpha's data: cached response still returns 100000.00 within the 20s window.
        $this->activeInvestment($alpha, 50000);
        $this->getJson('/api/v1/app/office/home', $headersA)
            ->assertOk()
            ->assertJsonPath('investment_pool', '100000.00');

        // ?fresh=1 bypasses the cache and returns the updated total.
        $this->getJson('/api/v1/app/office/home?fresh=1', $headersA)
            ->assertOk()
            ->assertJsonPath('investment_pool', '150000.00');
    }

    // ---- Helpers -------------------------------------------------------

    private function activeInvestment(Company $company, float $amount): Investment
    {
        return app(CompanyContext::class)->within($company, fn (): Investment => Investment::query()->create([
            'project_id' => $this->project($company, 'Running '.$company->id)->id,
            'investor_id' => $this->investor($company)->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->subDays(5)->toDateString(),
            'status' => Investment::STATUS_ACTIVE,
        ]));
    }

    private function pendingInvestment(Company $company, float $amount): Investment
    {
        return app(CompanyContext::class)->within($company, fn (): Investment => Investment::query()->create([
            'project_id' => $this->project($company, 'Pending '.$company->id)->id,
            'investor_id' => $this->investor($company)->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->toDateString(),
            'status' => Investment::STATUS_PENDING,
        ]));
    }

    private function pendingKycInvestor(Company $company): Investor
    {
        $investor = Investor::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Pending KYC '.(++self::$phone),
            'phone' => '0171100'.self::$phone,
        ]);
        $investor->forceFill([
            'kyc_status' => Investor::KYC_PENDING,
            'kyc_submitted_at' => now(),
        ])->save();

        return $investor;
    }

    private function project(Company $company, string $name): InvestmentProject
    {
        return InvestmentProject::query()->create([
            'company_id' => $company->id,
            'name' => $name.' '.uniqid(),
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->subDays(10)->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 0,
            'company_share_percent' => 60,
            'status' => 'running',
        ]);
    }

    private function investor(Company $company, string $name = 'Investor'): Investor
    {
        $investor = Investor::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $name.' '.(++self::$phone),
            'phone' => '0171100'.self::$phone,
        ]);
        $investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED, 'kyc_reviewed_at' => now()])->save();

        return $investor;
    }

    private function company(string $name, string $currency): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'H'.(++self::$prefix),
            'currency' => $currency,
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

    /** @param  list<Company>  $companies */
    private function staffOf(array $companies, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $index => $company) {
            $sync[$company->getKey()] = ['role' => $role, 'is_default' => $index === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }
}
