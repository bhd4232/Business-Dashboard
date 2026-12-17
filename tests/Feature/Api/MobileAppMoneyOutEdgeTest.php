<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\CapitalReturn;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\MobileAppToken;
use App\Models\PayoutBatch;
use App\Models\ProjectSettlement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Investment\PayoutBatchService;
use App\Services\Investment\SettlementService;
use App\Services\InvestorBankAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Edge cases for phase 2 O11 settlements, O12 capital returns, and O13 payout batches.
 */
class MobileAppMoneyOutEdgeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9500;

    private static int $phone = 5000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('local');
        Storage::fake(app(CompanyStorageService::class)->privateDiskName());
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_capital_return_rejects_future_date_unknown_method_other_company_account_and_bad_proof_type(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $investment = $this->maturedInvestment($alpha, 100000);
        $alphaAccount = $this->moneyAccount($alpha);
        $betaAccount = $this->moneyAccount($beta);
        $token = $this->tokenFor($this->staffOf($alpha, 'accountant'));

        $baseForm = [
            'target' => 'i:'.$investment->id,
            'amount' => '25000',
            'returned_on' => now()->toDateString(),
            'account_id' => $alphaAccount->id,
            'method' => 'bank',
        ];

        // Future date -> 422.
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [
            ...$baseForm,
            'returned_on' => now()->addDay()->toDateString(),
        ], $this->bearer($token))->assertStatus(422);

        // Unknown payment method -> 422.
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [
            ...$baseForm,
            'method' => 'crypto_gold',
        ], $this->bearer($token))->assertStatus(422);

        // Another company's money account -> refused (422).
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [
            ...$baseForm,
            'account_id' => $betaAccount->id,
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        // Disallowed proof file type (.exe) -> refused by CapitalReturnService (422).
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [
            ...$baseForm,
            'proof' => UploadedFile::fake()->create('payload.exe', 16, 'application/x-msdownload'),
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->assertSame(0, CapitalReturn::query()->withoutGlobalScopes()->count());
    }

    public function test_capital_return_image_proof_is_stored_on_private_disk_and_short_void_reason_is_refused(): void
    {
        $alpha = $this->company('Alpha');
        $investment = $this->maturedInvestment($alpha, 100000);
        $account = $this->moneyAccount($alpha);
        $token = $this->tokenFor($this->staffOf($alpha, 'accountant'));

        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [
            'target' => 'i:'.$investment->id,
            'amount' => '30000',
            'returned_on' => now()->toDateString(),
            'account_id' => $account->id,
            'method' => 'bank',
            'reference' => 'PROOF-1',
            'proof' => UploadedFile::fake()->image('bank-slip.png'),
        ], $this->bearer($token))->assertOk();

        $return = CapitalReturn::query()->withoutGlobalScopes()->sole();
        $this->assertNotNull($return->proof_path);
        $privateDisk = app(CompanyStorageService::class)->privateDiskName();
        Storage::disk($privateDisk)->assertExists($return->proof_path);

        // Void reason under 10 characters -> refused (422).
        $this->postJson("/api/v1/app/office/capital-returns/{$alpha->id}/{$return->id}/void", [
            'reason' => '123456789',
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->assertSame(CapitalReturn::STATUS_PAID, $return->fresh()->status);
    }

    public function test_batch_maker_cannot_approve_own_batch_and_unapproved_batch_cannot_complete(): void
    {
        $alpha = $this->company('Alpha');
        // Super admin has both payout_batch_create and payout_batch_approve, so maker-checker is what blocks self-approval.
        $maker = $this->staffOf($alpha, 'super_admin');
        $settler = $this->staffOf($alpha, 'manager');
        $batch = $this->batch($alpha, $maker, $settler);
        $makerToken = $this->tokenFor($maker);
        $base = "/api/v1/app/office/payout-batches/{$alpha->id}/{$batch->id}";

        // Maker trying to approve their own batch -> refused (422).
        $this->postJson($base.'/approve', [], $this->bearer($makerToken))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame(PayoutBatch::STATUS_DRAFT, $batch->fresh()->status);

        // Completing a batch that has not been approved yet -> refused (422).
        $this->postJson($base.'/complete', [
            'bank_reference' => 'REF-EARLY',
            'paid_on' => now()->toDateString(),
        ], $this->bearer($makerToken))->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame(PayoutBatch::STATUS_DRAFT, $batch->fresh()->status);
    }

    public function test_payout_in_live_batch_cannot_be_marked_paid_and_confirmed_settlement_cannot_be_reconfirmed(): void
    {
        $alpha = $this->company('Alpha');
        $accountant = $this->staffOf($alpha, 'accountant');
        $manager = $this->staffOf($alpha, 'manager');
        $batch = $this->batch($alpha, $accountant, $manager);
        $managerToken = $this->tokenFor($manager);

        $payout = $batch->items()->with('payable')->firstOrFail()->payable;
        $settlementId = $payout->settlement_id;

        // Re-confirming an already confirmed settlement -> refused (422).
        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlementId}/confirm", [], $this->bearer($managerToken))
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        // Marking a payout paid while it belongs to a live batch -> refused (422).
        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlementId}/payouts/{$payout->id}/paid", [], $this->bearer($managerToken))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame('pending', $payout->fresh()->payment_status);
    }

    // ---- Helpers (copied from MobileAppMoneyOutApiTest) ----------------

    private function settlement(Company $company, User $by, string $name): ProjectSettlement
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $by, $name): ProjectSettlement {
            $project = $this->project($company, $name, 'closed');

            foreach ([60000, 40000] as $amount) {
                Investment::query()->create(['project_id' => $project->id, 'investor_id' => $this->investor($company)->id, 'amount' => $amount, 'payment_method' => 'bank', 'invested_at' => now()->subDays(60)->toDateString()]);
            }

            return app(SettlementService::class)->calculateAndSettle($project, 0, $by->id, manualNetProfit: 20000);
        });
    }

    private function batch(Company $company, User $maker, User $settler): PayoutBatch
    {
        $settlement = $this->settlement($company, $settler, 'Batch project '.$company->id);

        return app(CompanyContext::class)->within($company, function () use ($settlement, $maker, $settler): PayoutBatch {
            app(SettlementService::class)->confirmSettlement($settlement, $settler->id);
            $accounts = app(InvestorBankAccountService::class);

            foreach ($settlement->payouts()->with('investor')->get() as $index => $payout) {
                $account = $accounts->add($payout->investor, [
                    'type' => InvestorBankAccount::TYPE_BANK,
                    'bank_name' => 'NCC Bank',
                    'branch_name' => 'Motijheel',
                    'routing_number' => '160271234',
                    'account_name' => 'Holder',
                    'account_number' => '123456789012'.$index,
                ], 'admin');
                $accounts->approve($account, $settler);
            }

            $service = app(PayoutBatchService::class);

            return $service->create($maker, $service->payables()['eligible']->keys()->all(), null, now()->toDateString());
        });
    }

    private function maturedInvestment(Company $company, float $amount): Investment
    {
        return app(CompanyContext::class)->within($company, fn (): Investment => Investment::query()->create([
            'project_id' => $this->project($company, 'Running '.$company->id, 'running')->id,
            'investor_id' => $this->investor($company, 'Karim')->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->subMonths(6)->subDay()->toDateString(),
            'tenor_months' => 6,
        ])->refresh());
    }

    private function moneyAccount(Company $company): Account
    {
        return app(CompanyContext::class)->within($company, fn (): Account => Account::query()->create(['name' => 'Bank '.$company->name, 'type' => 'bank', 'opening_balance' => 1000000]));
    }

    private function project(Company $company, string $name, string $status): InvestmentProject
    {
        return InvestmentProject::query()->create([
            'company_id' => $company->id,
            'name' => $name,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->subDays(60)->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 0,
            'company_share_percent' => 60,
            'status' => $status,
        ]);
    }

    private function investor(Company $company, string $name = 'Investor'): Investor
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name.' '.(++self::$phone), 'phone' => '0171100'.self::$phone]);
        $investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED, 'kyc_reviewed_at' => now()])->save();

        return $investor;
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'E'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.strtolower($name).'-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.self::$prefix.'.test',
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

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }
}
