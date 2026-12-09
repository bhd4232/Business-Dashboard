<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\ProjectSettlement;
use App\Models\SettlementPayout;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileAppInvestorIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 7000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_same_company_investors_cannot_see_each_others_projects_payouts_statement_or_documents(): void
    {
        $company = $this->portalCompany('Alpha');

        $accountA = $this->activeAccount($company, '01711000101', 'Investor A');
        $accountB = $this->activeAccount($company, '01711000102', 'Investor B');

        $dataA = $this->seedInvestorPortfolio($company, $accountA->investor, 'PA-1', 100000, 15000, 'Doc A');
        $dataB = $this->seedInvestorPortfolio($company, $accountB->investor, 'PB-1', 250000, 35000, 'Doc B');

        $headersA = $this->bearer($this->tokenFor($accountA));

        // Projects list: only A's project, never B's.
        $projects = $this->getJson('/api/v1/app/investor/projects', $headersA)->assertOk()->json('items');
        $projectCodes = array_column($projects, 'code');
        $this->assertContains('PA-1', $projectCodes);
        $this->assertNotContains('PB-1', $projectCodes);

        // Direct project detail: A's own succeeds, B's is refused (404/403).
        $this->getJson("/api/v1/app/investor/projects/{$company->id}/{$dataA['project']->id}", $headersA)->assertOk();
        $bProjectStatus = $this->getJson("/api/v1/app/investor/projects/{$company->id}/{$dataB['project']->id}", $headersA)->status();
        $this->assertContains($bProjectStatus, [403, 404], 'Investor A must not view Investor B project detail');

        // Payouts list: only A's payout, never B's.
        $payouts = $this->getJson('/api/v1/app/investor/payouts', $headersA)->assertOk()->json('items');
        $payoutKeys = array_column($payouts, 'key');
        $this->assertContains("{$company->id}-{$dataA['payout']->id}", $payoutKeys);
        $this->assertNotContains("{$company->id}-{$dataB['payout']->id}", $payoutKeys);
        // The row carries the reference and the next-cycle choice, as the web's Payouts page.
        $this->assertArrayHasKey('payment_reference', $payouts[0]);
        $this->assertArrayHasKey('election', $payouts[0]);

        // Statement: only A's project entries, never B's.
        $statement = $this->getJson('/api/v1/app/investor/statement', $headersA)->assertOk()->json('items');
        $statementText = json_encode($statement) ?: '';
        $this->assertStringContainsString('PA-1', $statementText);
        $this->assertStringNotContainsString('PB-1', $statementText);

        // Documents list: only A's document, never B's.
        $docs = $this->getJson('/api/v1/app/investor/documents', $headersA)->assertOk()->json('items');
        $docIds = array_column($docs, 'id');
        $this->assertContains($dataA['document']->id, $docIds);
        $this->assertNotContains($dataB['document']->id, $docIds);

        // Direct document download for B's document: refused (404/403).
        $bDocStatus = $this->get("/api/v1/app/investor/documents/{$company->id}/{$dataB['document']->id}/download", $headersA)->status();
        $this->assertContains($bDocStatus, [403, 404], 'Investor A must not download Investor B document');
    }

    public function test_different_company_investors_cannot_see_each_others_data(): void
    {
        $alpha = $this->portalCompany('Alpha');
        $beta = $this->portalCompany('Beta');

        $accountA = $this->activeAccount($alpha, '01711000201', 'Alpha Investor');
        $accountB = $this->activeAccount($beta, '01711000202', 'Beta Investor');

        $dataA = $this->seedInvestorPortfolio($alpha, $accountA->investor, 'AL-1', 120000, 12000, 'Alpha Doc');
        $dataB = $this->seedInvestorPortfolio($beta, $accountB->investor, 'BE-1', 300000, 40000, 'Beta Doc');

        $headersA = $this->bearer($this->tokenFor($accountA));

        // Lists only contain Alpha's records, never Beta's.
        $projectCodes = array_column($this->getJson('/api/v1/app/investor/projects', $headersA)->assertOk()->json('items'), 'code');
        $this->assertContains('AL-1', $projectCodes);
        $this->assertNotContains('BE-1', $projectCodes);

        $payoutKeys = array_column($this->getJson('/api/v1/app/investor/payouts', $headersA)->assertOk()->json('items'), 'key');
        $this->assertContains("{$alpha->id}-{$dataA['payout']->id}", $payoutKeys);
        $this->assertNotContains("{$beta->id}-{$dataB['payout']->id}", $payoutKeys);

        $statementText = json_encode($this->getJson('/api/v1/app/investor/statement', $headersA)->assertOk()->json('items')) ?: '';
        $this->assertStringContainsString('AL-1', $statementText);
        $this->assertStringNotContainsString('BE-1', $statementText);

        $docIds = array_column($this->getJson('/api/v1/app/investor/documents', $headersA)->assertOk()->json('items'), 'id');
        $this->assertContains($dataA['document']->id, $docIds);
        $this->assertNotContains($dataB['document']->id, $docIds);

        // Direct IDs in Beta are refused (404/403).
        $bProjectStatus = $this->getJson("/api/v1/app/investor/projects/{$beta->id}/{$dataB['project']->id}", $headersA)->status();
        $this->assertContains($bProjectStatus, [403, 404], 'Alpha investor must not open Beta project');

        $bDocStatus = $this->get("/api/v1/app/investor/documents/{$beta->id}/{$dataB['document']->id}/download", $headersA)->status();
        $this->assertContains($bDocStatus, [403, 404], 'Alpha investor must not download Beta document');
    }

    public function test_office_and_investor_tokens_cannot_cross_sides(): void
    {
        $company = $this->company('Both', [
            'ims_enabled' => true,
            'ims_domain' => 'ims-both.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-both.test',
        ]);

        $staff = $this->staffOf($company, 'super_admin');
        $account = $this->activeAccount($company, '01711000301', 'Investor C');

        $officeHeaders = $this->bearer($this->tokenFor($staff));
        $investorHeaders = $this->bearer($this->tokenFor($account));

        // Office token on investor routes -> 401/403.
        foreach (['/api/v1/app/investor/home', '/api/v1/app/investor/projects', '/api/v1/app/investor/payouts', '/api/v1/app/investor/statement', '/api/v1/app/investor/documents', '/api/v1/app/investor/notifications'] as $uri) {
            $this->assertContains($this->getJson($uri, $officeHeaders)->status(), [401, 403], "Office token must be refused on {$uri}");
            $this->assertSame(401, $this->getJson($uri)->status(), "Unauthenticated request must get 401 on {$uri}");
        }

        // Investor token on office routes -> 401/403.
        foreach (['/api/v1/app/office/home', '/api/v1/app/office/investment', '/api/v1/app/office/todo', '/api/v1/app/office/investors', '/api/v1/app/office/projects', '/api/v1/app/office/money', '/api/v1/app/office/kyc', '/api/v1/app/office/requests', '/api/v1/app/office/drafts', '/api/v1/app/office/proposals', '/api/v1/app/office/support', '/api/v1/app/office/notifications'] as $uri) {
            $this->assertContains($this->getJson($uri, $investorHeaders)->status(), [401, 403], "Investor token must be refused on {$uri}");
            $this->assertSame(401, $this->getJson($uri)->status(), "Unauthenticated request must get 401 on {$uri}");
        }
    }

    // ---- Helpers -------------------------------------------------------

    /** @return array{project: InvestmentProject, investment: Investment, payout: SettlementPayout, document: InvestmentDocument} */
    private function seedInvestorPortfolio(Company $company, Investor $investor, string $code, int $amount, int $profit, string $docLabel): array
    {
        $project = InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_code' => $code,
            'name' => 'Project '.$code,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->subDays(30)->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'settled',
        ]);

        $investment = Investment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'investor_id' => $investor->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->subDays(25)->toDateString(),
            'status' => Investment::STATUS_ACTIVE,
        ]);

        $settler = $this->staffOf($company, 'super_admin');

        $settlement = ProjectSettlement::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'total_revenue' => $amount + ($profit * 2),
            'total_cost' => $amount,
            'net_profit' => $profit * 2,
            'investor_pool_amount' => $profit,
            'channel_partner_amount' => 0,
            'company_net_amount' => $profit,
            'outcome' => 'profit',
            'basis' => ProjectSettlement::BASIS_SALES,
            'status' => 'confirmed',
            'settled_by' => $settler->id,
            'settled_at' => now()->subDays(2),
        ]);

        $payout = SettlementPayout::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'settlement_id' => $settlement->id,
            'investor_id' => $investor->id,
            'investment_amount' => $amount,
            'principal_returned_amount' => $amount,
            'profit_share_amount' => $profit,
            'capital_loss_amount' => 0,
            'total_payout' => $amount + $profit,
            'payment_status' => 'paid',
            'paid_at' => now()->subDay()->toDateString(),
        ]);

        $document = InvestmentDocument::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'documentable_type' => (new Investor)->getMorphClass(),
            'documentable_id' => $investor->id,
            'file_path' => $company->storageRoot()."/private/{$code}.pdf",
            'file_type' => 'pdf',
            'category' => 'signed_contract',
            'label' => $docLabel,
        ]);

        return [
            'project' => $project,
            'investment' => $investment,
            'payout' => $payout,
            'document' => $document,
        ];
    }

    private function portalCompany(string $name): Company
    {
        return $this->company($name, [
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'.test',
        ]);
    }

    private function company(string $name, array $attributes = []): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'I'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            ...$attributes,
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    private function investor(Company $company, string $phone, string $name): Investor
    {
        return Investor::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $name,
            'phone' => $phone,
        ]);
    }

    private function activeAccount(Company $company, string $phone, string $name): InvestorPortalAccount
    {
        $account = app(InvestorPortalAccountService::class)->ensureAccount($this->investor($company, $phone, $name));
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
