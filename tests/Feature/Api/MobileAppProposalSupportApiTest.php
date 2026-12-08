<?php

namespace Tests\Feature\Api;

use App\Ims\Support\SupportService;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\ProfitProposal;
use App\Models\ProjectSettlement;
use App\Models\StorefrontSetting;
use App\Models\SupportThread;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The IMS app's phase 2 office pages O10 profit proposals and O16 support
 * messages (docs/mobile-app/ARCHITECTURE.md): the web's own permissions and
 * services, the web form's checks, and no other company's records.
 */
class MobileAppProposalSupportApiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 8000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- O10 Profit proposals -----------------------------------------

    public function test_a_proposal_is_listed_and_accepted_into_a_draft_settlement(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $proposal = $this->proposal($alpha, 'Dates import', 12000);
        $this->proposal($gamma, 'Hidden', 500);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $list = $this->getJson('/api/v1/app/office/proposals', $this->bearer($token))->assertOk();
        $this->assertSame(['Dates import'], array_column($list->json('items'), 'project'));
        $this->assertSame('12000.00', $list->json('items.0.net_profit'));
        $this->assertTrue($list->json('items.0.can_decide'));
        $this->assertCount(2, $list->json('outcomes'));

        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$proposal->id}/accept", [], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Draft settlement made. Review and confirm it.');

        $proposal->refresh();
        $this->assertSame(ProfitProposal::STATUS_APPROVED, $proposal->status);
        $this->assertSame('draft', ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($proposal->settlement_id)->status);

        // Decided once; a second decision is the service's own refusal.
        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$proposal->id}/dismiss", ['reason' => 'Changed my mind'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_a_loss_needs_who_bears_it_and_why(): void
    {
        $alpha = $this->company('Alpha');
        $proposal = $this->proposal($alpha, 'Loss project', -3000);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $url = "/api/v1/app/office/proposals/{$alpha->id}/{$proposal->id}/accept";

        $this->getJson('/api/v1/app/office/proposals', $this->bearer($token))->assertJsonPath('items.0.is_loss', true);
        $this->postJson($url, ['outcome' => 'profit', 'loss_reason' => 'Prices fell'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Choose who bears the loss.');
        $this->postJson($url, ['outcome' => 'loss_investor_borne'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Write why the loss happened.');
        $this->assertSame(ProfitProposal::STATUS_PENDING, $proposal->refresh()->status);

        $this->postJson($url, ['outcome' => 'loss_investor_borne', 'loss_reason' => 'Prices fell'], $this->bearer($token))->assertOk();
        $this->assertSame(ProfitProposal::STATUS_APPROVED, $proposal->refresh()->status);
    }

    public function test_profit_is_entered_by_hand_and_a_proposal_is_dismissed_with_a_reason(): void
    {
        $alpha = $this->company('Alpha');
        $byHand = $this->proposal($alpha, 'By hand', 100);
        $dismissed = $this->proposal($alpha, 'Dismissed', 100);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$byHand->id}/by-hand", ['net_profit' => -5], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$byHand->id}/by-hand", ['net_profit' => 5000], $this->bearer($token))->assertOk();
        $byHand->refresh();
        $this->assertSame(ProfitProposal::STATUS_APPROVED, $byHand->status);
        $this->assertEquals(5000, ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($byHand->settlement_id)->net_profit);

        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$dismissed->id}/dismiss", ['reason' => 'no'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$dismissed->id}/dismiss", ['reason' => 'Figures are wrong'], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Proposal dismissed');
        $this->assertSame(ProfitProposal::STATUS_DISMISSED, $dismissed->refresh()->status);
    }

    public function test_an_accountant_sees_proposals_but_cannot_decide_and_other_companies_are_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $proposal = $this->proposal($alpha, 'Dates import', 100);
        $hidden = $this->proposal($gamma, 'Hidden', 100);
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson('/api/v1/app/office/proposals', $this->bearer($accountant))->assertOk()->assertJsonPath('items.0.can_decide', false);
        $this->postJson("/api/v1/app/office/proposals/{$alpha->id}/{$proposal->id}/accept", [], $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/proposals/{$gamma->id}/{$hidden->id}/accept", [], $this->bearer($manager))->assertNotFound();
        $this->assertSame(ProfitProposal::STATUS_PENDING, $hidden->refresh()->status);
    }

    // ---- O16 Support messages -----------------------------------------

    public function test_a_question_is_read_and_answered_and_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $thread = $this->thread($alpha, '01711000801', 'When is the payout?');
        $this->thread($gamma, '01711000802', 'Hidden question');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $list = $this->getJson('/api/v1/app/office/support', $this->bearer($token))->assertOk();
        $this->assertSame(['When is the payout?'], array_column($list->json('items'), 'subject'));
        $this->assertTrue($list->json('items.0.unread'));

        $this->getJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_reply', true)
            ->assertJsonPath('messages.0.from_staff', false)
            ->assertJsonPath('messages.0.body', 'Please tell me the date.');
        $this->assertFalse((bool) $thread->refresh()->staff_unread, 'opening it marks it read, as on the web');

        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/reply", ['body' => '   '], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/reply", ['body' => 'Next Sunday.', 'close' => true], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Answer sent');

        $thread->refresh();
        $this->assertSame(SupportThread::STATUS_CLOSED, $thread->status);
        $this->assertTrue($thread->messages()->where('from_staff', true)->where('body', 'Next Sunday.')->exists());

        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/close", [], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_an_accountant_reads_support_but_cannot_answer_and_other_companies_are_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $thread = $this->thread($alpha, '01711000811', 'A question');
        $hidden = $this->thread($gamma, '01711000812', 'Hidden question');
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}", $this->bearer($accountant))
            ->assertOk()->assertJsonPath('can_reply', false)->assertJsonPath('can_close', false);
        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/reply", ['body' => 'Hello'], $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/close", [], $this->bearer($accountant))->assertForbidden();
        $this->getJson("/api/v1/app/office/support/{$gamma->id}/{$hidden->id}", $this->bearer($manager))->assertNotFound();

        $this->postJson("/api/v1/app/office/support/{$alpha->id}/{$thread->id}/close", [], $this->bearer($manager))
            ->assertOk()->assertJsonPath('message', 'Conversation closed');
        $this->assertSame(SupportThread::STATUS_CLOSED, $thread->refresh()->status);
    }

    public function test_investors_cannot_open_these_office_pages(): void
    {
        $company = $this->company('Alpha');
        $account = $this->account($this->investor($company, '01711000821'));
        $token = $this->tokenFor($account);

        foreach (['proposals', 'support'] as $page) {
            $status = $this->getJson('/api/v1/app/office/'.$page, $this->bearer($token))->status();
            $this->assertContains($status, [401, 403], $page);
        }
    }

    // ---- Helpers -------------------------------------------------------

    /** A pending proposal for a closed project with one investor, as the daily job makes it. */
    private function proposal(Company $company, string $projectName, float $netProfit): ProfitProposal
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $projectName, $netProfit): ProfitProposal {
            $project = InvestmentProject::query()->create([
                'company_id' => $company->id,
                'name' => $projectName,
                'duration_type' => 'custom_days',
                'trade_cycle_days' => 60,
                'start_date' => now()->subDays(60)->toDateString(),
                'investor_share_percent' => 35,
                'channel_partner_share_percent' => 0,
                'company_share_percent' => 65,
                'status' => 'closed',
            ]);
            $investor = $this->investor($company, '0171'.random_int(1000000, 9999999), 'Investor of '.$projectName);
            $investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED, 'kyc_reviewed_at' => now()])->save();
            Investment::query()->create(['project_id' => $project->id, 'investor_id' => $investor->id, 'amount' => 100000, 'payment_method' => 'bank', 'invested_at' => now()->subDays(60)->toDateString()]);

            return ProfitProposal::query()->create([
                'company_id' => $company->id,
                'project_id' => $project->id,
                'period_start' => now()->subDays(60)->toDateString(),
                'period_end' => now()->toDateString(),
                'figures' => ['revenue' => max($netProfit, 0) + 1000, 'costs' => ['total' => 1000 - min($netProfit, 0)], 'net_profit' => $netProfit, 'shared_products' => 0],
                'status' => ProfitProposal::STATUS_PENDING,
            ]);
        });
    }

    /** An open question from an investor, not yet read by the office. */
    private function thread(Company $company, string $phone, string $subject): SupportThread
    {
        return app(CompanyContext::class)->within($company, fn (): SupportThread => app(SupportService::class)
            ->open($this->account($this->investor($company, $phone)), $subject, 'Please tell me the date.'));
    }

    private function account(Investor $investor): InvestorPortalAccount
    {
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        return $account;
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'P'.(++self::$prefix),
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

    private function investor(Company $company, string $phone, string $name = 'Rahim'): Investor
    {
        return Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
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
