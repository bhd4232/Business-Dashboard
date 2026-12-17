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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Approvals company tabs (owner 2026-12-10): the to-do lines company by
 * company (`by_company` on /office/todo, `todo_by_company` on /office/home),
 * next to the old summed lines that stay as they were.
 */
class MobileAppOfficeTodoByCompanyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 8700;

    private static int $phone = 7000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_staff_without_ims_office_access_get_403(): void
    {
        $company = $this->company('Shop Co', 'BDT');
        $this->pendingInvestment($company, 10000);
        $staff = $this->staffOf([$company], 'sales_staff');
        $headers = $this->bearer($this->tokenFor($staff));

        $this->getJson('/api/v1/app/office/todo', $headers)
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
        $this->getJson('/api/v1/app/office/home', $headers)
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
    }

    public function test_a_company_the_person_may_not_open_never_appears(): void
    {
        $allowed = $this->company('Allowed Co', 'BDT');
        $forbidden = $this->company('Forbidden Co', 'BDT');

        $this->pendingInvestment($allowed, 10000);
        $this->pendingInvestment($forbidden, 50000);
        $this->pendingKycInvestor($forbidden);

        $headers = $this->bearer($this->tokenFor($this->staffOf([$allowed], 'manager')));

        $byCompany = $this->getJson('/api/v1/app/office/todo', $headers)->assertOk()->json('by_company');
        $this->assertSame([$allowed->id], array_column($byCompany, 'company_id'));
        $this->assertNotContains('Forbidden Co', array_column($byCompany, 'company_name'));

        $home = $this->getJson('/api/v1/app/office/home', $headers)->assertOk();
        $this->assertSame([$allowed->id], array_column($home->json('todo_by_company'), 'company_id'));
    }

    public function test_two_companies_waiting_give_two_tabs_of_rows_and_the_sum_is_unchanged(): void
    {
        $alpha = $this->company('Noor Solar', 'BDT');
        $beta = $this->company('Beta Trade', 'BDT');
        $idle = $this->company('Idle Co', 'BDT');

        $this->pendingInvestment($alpha, 10000);
        $this->pendingInvestment($beta, 20000);
        $this->pendingInvestment($beta, 30000);
        $this->pendingKycInvestor($beta);

        $headers = $this->bearer($this->tokenFor($this->staffOf([$alpha, $beta, $idle], 'manager')));

        $response = $this->getJson('/api/v1/app/office/todo', $headers)->assertOk();
        $byCompany = collect($response->json('by_company'))->keyBy('company_name');

        // A company with nothing waiting has no tab.
        $this->assertSame(['Beta Trade', 'Noor Solar'], $byCompany->keys()->sort()->values()->all());

        $alphaLines = collect($byCompany['Noor Solar']['items'])->keyBy('key');
        $this->assertSame(1, $alphaLines['pending_money']['count']);
        $this->assertSame($alpha->id, $alphaLines['pending_money']['company_id']);
        $this->assertSame('Noor Solar', $alphaLines['pending_money']['company_name']);
        $this->assertFalse($alphaLines->has('kyc'));

        $betaLines = collect($byCompany['Beta Trade']['items'])->keyBy('key');
        $this->assertSame(2, $betaLines['pending_money']['count']);
        $this->assertSame(1, $betaLines['kyc']['count']);

        // The old summed lines stay as they were: per company adds up to "All".
        $summed = collect($response->json('items'))->keyBy('key');
        $this->assertSame(3, $summed['pending_money']['count']);
        $perCompanyTotal = $byCompany->sum(fn (array $c): int => collect($c['items'])->sum('count'));
        $this->assertSame($summed->sum('count'), $perCompanyTotal);

        $home = $this->getJson('/api/v1/app/office/home', $headers)->assertOk();
        $this->assertCount(2, $home->json('todo_by_company'));
        $this->assertSame($perCompanyTotal, $home->json('office_pending'));
    }

    // ---- Helpers -------------------------------------------------------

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
