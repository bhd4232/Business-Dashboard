<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\CapitalReturn;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\PayoutBatch;
use App\Models\PayoutBatchItem;
use App\Models\ProjectSettlement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Investment\PayoutBatchService;
use App\Services\Investment\SettlementService;
use App\Services\InvestorBankAccountService;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The IMS app's phase 2 office pages O11 settlements, O12 capital returns and
 * O13 payout batches (docs/mobile-app/ARCHITECTURE.md): the web's own
 * permissions and services, maker-checker on batches, and no other
 * company's records.
 */
class MobileAppMoneyOutApiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9000;

    private static int $phone = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('local');
        Storage::fake(app(CompanyStorageService::class)->privateDiskName());
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- O11 Settlements -----------------------------------------------

    public function test_a_draft_settlement_is_confirmed_and_a_payout_marked_paid(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $manager = $this->staffOf($alpha, 'manager');
        $settlement = $this->settlement($alpha, $manager, 'Dates import');
        $this->settlement($gamma, $this->staffOf($gamma, 'manager'), 'Hidden');
        $token = $this->tokenFor($manager);

        $list = $this->getJson('/api/v1/app/office/settlements', $this->bearer($token))->assertOk();
        $this->assertSame(['Dates import'], array_column($list->json('items'), 'project'));
        $this->assertSame('draft', $list->json('items.0.status'));

        $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}", $this->bearer($token))
            ->assertOk()->assertJsonPath('can_confirm', true)->assertJsonPath('payouts.0.can_mark_paid', false);

        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}/confirm", [], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'The investors can see their profit now');
        $this->assertSame('confirmed', $settlement->fresh()->status);

        // Confirmed once; again is the service's own refusal.
        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}/confirm", [], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        $detail = $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}", $this->bearer($token))
            ->assertOk()->assertJsonPath('can_confirm', false)->assertJsonPath('payouts.0.can_mark_paid', true);
        $payout = $detail->json('payouts.0.id');

        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}/payouts/{$payout}/paid", [], $this->bearer($token))->assertOk();
        $this->assertSame('paid', $settlement->payouts()->findOrFail($payout)->payment_status);
        // One of two payouts paid: the settlement stays confirmed until the other is paid too.
        $this->assertSame('confirmed', $settlement->fresh()->status);
        $this->assertSame(1, $settlement->payouts()->where('payment_status', 'pending')->count());
    }

    public function test_an_accountant_sees_settlements_but_cannot_confirm_and_other_companies_are_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $settlement = $this->settlement($alpha, $this->staffOf($alpha, 'manager'), 'Dates import');
        $hidden = $this->settlement($gamma, $this->staffOf($gamma, 'manager'), 'Hidden');
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}", $this->bearer($accountant))
            ->assertOk()->assertJsonPath('can_confirm', false);
        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}/confirm", [], $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/settlements/{$gamma->id}/{$hidden->id}/confirm", [], $this->bearer($manager))->assertNotFound();
        $this->assertSame('draft', $hidden->fresh()->status);
    }

    // ---- O12 Capital returns -------------------------------------------

    public function test_matured_capital_is_listed_and_paid_back_with_a_proof(): void
    {
        $alpha = $this->company('Alpha');
        $investment = $this->maturedInvestment($alpha, 100000);
        $account = $this->moneyAccount($alpha);
        $token = $this->tokenFor($this->staffOf($alpha, 'accountant'));

        $list = $this->getJson('/api/v1/app/office/capital-returns', $this->bearer($token))->assertOk()->assertJsonPath('can_pay', true);
        $this->assertSame('i:'.$investment->id, $list->json('due.0.target'));
        $this->assertSame('100000.00', $list->json('due.0.outstanding'));
        $this->assertContains($account->id, array_column($list->json('accounts'), 'id'));

        $form = ['target' => 'i:'.$investment->id, 'amount' => '150000', 'returned_on' => now()->toDateString(), 'account_id' => $account->id, 'method' => 'bank'];
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", $form, $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [...$form, 'amount' => '40000', 'method' => 'gold'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Choose how it was paid.');
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [...$form, 'amount' => '40000', 'returned_on' => now()->addDay()->toDateString()], $this->bearer($token))
            ->assertStatus(422);

        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", [...$form, 'amount' => '40000', 'reference' => 'TXN-9', 'proof' => UploadedFile::fake()->image('slip.png')], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Capital paid back');

        $return = CapitalReturn::query()->withoutGlobalScopes()->sole();
        $this->assertEquals(40000, $return->amount);
        $this->assertSame('TXN-9', $return->reference);
        $this->assertNotNull($return->proof_path);
        $this->assertNotNull($return->voucher_id);

        $paid = $this->getJson('/api/v1/app/office/capital-returns', $this->bearer($token))->assertOk();
        $this->assertSame('60000.00', $paid->json('due.0.outstanding'));
        $this->assertTrue($paid->json('paid.0.has_proof'));
        $this->assertTrue($paid->json('paid.0.can_void'));

        $this->postJson("/api/v1/app/office/capital-returns/{$alpha->id}/{$return->id}/void", ['reason' => 'short'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/capital-returns/{$alpha->id}/{$return->id}/void", ['reason' => 'Paid to the wrong account'], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Return voided');
        $this->assertSame(CapitalReturn::STATUS_VOIDED, $return->fresh()->status);
    }

    public function test_a_manager_sees_capital_returns_but_cannot_pay_and_other_companies_are_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $investment = $this->maturedInvestment($alpha, 50000);
        $account = $this->moneyAccount($alpha);
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $gammaAccountant = $this->tokenFor($this->staffOf($gamma, 'accountant'));
        $form = ['target' => 'i:'.$investment->id, 'amount' => '1000', 'returned_on' => now()->toDateString(), 'account_id' => $account->id, 'method' => 'bank'];

        $this->getJson('/api/v1/app/office/capital-returns', $this->bearer($manager))
            ->assertOk()->assertJsonPath('can_pay', false)->assertJsonPath('accounts', []);
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", $form, $this->bearer($manager))->assertForbidden();
        $this->post("/api/v1/app/office/capital-returns/{$alpha->id}/pay", $form, $this->bearer($gammaAccountant))->assertNotFound();
        $this->assertSame(0, CapitalReturn::query()->withoutGlobalScopes()->count());
    }

    // ---- O13 Payout batches --------------------------------------------

    public function test_a_batch_is_approved_by_someone_else_then_recorded_as_paid(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $accountantUser = $this->staffOf($alpha, 'accountant');
        $managerUser = $this->staffOf($alpha, 'manager');
        $batch = $this->batch($alpha, $accountantUser, $managerUser);
        $this->batch($gamma, $this->staffOf($gamma, 'accountant'), $this->staffOf($gamma, 'manager'));
        $accountant = $this->tokenFor($accountantUser);
        $manager = $this->tokenFor($managerUser);
        $base = "/api/v1/app/office/payout-batches/{$alpha->id}/{$batch->id}";

        $list = $this->getJson('/api/v1/app/office/payout-batches', $this->bearer($manager))->assertOk();
        $this->assertSame([$batch->id], array_column($list->json('items'), 'id'));

        // The maker cannot approve; an accountant has no approve permission anyway.
        $this->getJson($base, $this->bearer($accountant))->assertOk()->assertJsonPath('can_approve', false)->assertJsonPath('made_by_you', true);
        $this->postJson($base.'/approve', [], $this->bearer($accountant))->assertForbidden();

        $this->getJson($base, $this->bearer($manager))->assertOk()->assertJsonPath('can_approve', true)->assertJsonPath('can_complete', false);
        $this->postJson($base.'/approve', [], $this->bearer($manager))->assertOk()->assertJsonPath('message', 'Batch approved');

        $detail = $this->getJson($base, $this->bearer($accountant))->assertOk()->assertJsonPath('can_complete', true);
        $this->assertCount(2, $detail->json('items'));
        $this->assertTrue($detail->json('items.0.can_mark_failed'));
        $this->assertStringNotContainsString('1234567890', (string) $detail->getContent(), 'only the last 4 digits of an account go to the phone');
        $failed = $detail->json('items.1.id');

        $this->postJson($base."/items/{$failed}/failed", ['reason' => ''], $this->bearer($accountant))->assertStatus(422);
        $this->postJson($base."/items/{$failed}/failed", ['reason' => 'Account closed'], $this->bearer($accountant))->assertOk();
        $this->assertSame(PayoutBatchItem::STATUS_FAILED, PayoutBatchItem::query()->withoutGlobalScopes()->findOrFail($failed)->status);

        $this->postJson($base.'/complete', ['bank_reference' => '', 'paid_on' => now()->toDateString()], $this->bearer($accountant))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson($base.'/complete', ['bank_reference' => 'NCC-REF-1', 'paid_on' => now()->toDateString()], $this->bearer($accountant))
            ->assertOk()->assertJsonPath('message', 'Batch recorded as paid');
        $this->assertSame(PayoutBatch::STATUS_COMPLETED, $batch->fresh()->status);

        $this->postJson($base.'/cancel', ['reason' => 'Too late'], $this->bearer($manager))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_batches_are_closed_to_staff_without_batch_rights_to_other_companies_and_to_investors(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $hidden = $this->batch($gamma, $this->staffOf($gamma, 'accountant'), $this->staffOf($gamma, 'manager'));
        $viewer = $this->tokenFor($this->staffOf($alpha, 'viewer'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->assertContains($this->getJson('/api/v1/app/office/payout-batches', $this->bearer($viewer))->status(), [401, 403]);
        $this->getJson("/api/v1/app/office/payout-batches/{$gamma->id}/{$hidden->id}", $this->bearer($manager))->assertNotFound();
        $this->postJson("/api/v1/app/office/payout-batches/{$gamma->id}/{$hidden->id}/approve", [], $this->bearer($manager))->assertNotFound();

        $account = app(InvestorPortalAccountService::class)->ensureAccount($this->investor($alpha, 'Rahim'));
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();
        $investor = $this->tokenFor($account);

        foreach (['settlements', 'capital-returns', 'payout-batches'] as $page) {
            $this->assertContains($this->getJson('/api/v1/app/office/'.$page, $this->bearer($investor))->status(), [401, 403], $page);
        }
    }

    // ---- Helpers -------------------------------------------------------

    /** A draft settlement of a closed project with two investors, profit entered by hand. */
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

    /** A draft batch of a confirmed settlement's two payouts, made by $maker. */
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

    /** An ungrouped investment whose 6-month tenor has ended. */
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
            'invoice_prefix' => 'M'.(++self::$prefix),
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
