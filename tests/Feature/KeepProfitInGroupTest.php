<?php

namespace Tests\Feature;

use App\Filament\Investor\Pages\Requests;
use App\Filament\Resources\InvestorDrafts\InvestorDraftResource;
use App\Filament\Resources\InvestorDrafts\Pages\ListInvestorDrafts;
use App\Filament\Resources\InvestorRequests\Pages\ListInvestorRequests;
use App\Filament\Resources\ProjectSettlements\Pages\ViewProjectSettlement;
use App\Filament\Resources\ProjectSettlements\RelationManagers\PayoutsRelationManager;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\InvestmentWithdrawalNotice;
use App\Models\Investor;
use App\Models\InvestorCycleElection;
use App\Models\InvestorDraft;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\InvestorPortalAccount;
use App\Models\InvestorRequest;
use App\Models\ProjectCostItem;
use App\Models\SettlementPayout;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\Investment\CycleElectionService;
use App\Services\Investment\InvestmentTargets;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\InvestorImportService;
use App\Services\Investment\SettlementService;
use App\Services\InvestorPortalAccountService;
use App\Services\InvestorRequestService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Group-based investment, phase G3 (16_INVESTOR_GROUPS_PLAN.md): new money
 * (top-up, reinvest, imports and sign-ups) joins an OPEN GROUP as a new member
 * and never a running one; a withdrawal notice is about a group. Everything
 * that books money is checked once, and only once.
 */
class KeepProfitInGroupTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $staff;

    private FundSource $fundSource;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-10 10:00:00');

        $this->company = Company::query()->create([
            'name' => 'Money Co',
            'slug' => 'money-co',
            'domain' => 'money.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'MNY',
            'currency' => 'BDT',
            'timezone' => 'UTC',
            'is_active' => true,
            'investor_portal_enabled' => true,
        ]);
        StorefrontSetting::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'site_type' => StorefrontSetting::SITE_BLADE]);
        app(CompanyContext::class)->set($this->company);
        $this->staff = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->staff);

        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        $this->fundSource = FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ----------------------------------------------------- keep profit in group

    /** @return array{0: InvestorGroup, 1: InvestorGroupMember, 2: SettlementPayout} */
    private function settledGroupCycle(bool $nextStarted = false): array
    {
        $group = $this->group(['receiving_fund_source_id' => $this->fundSource->id, 'payout_fund_source_id' => $this->fundSource->id, 'investor_share_percent' => 40, 'channel_partner_share_percent' => 10, 'company_share_percent' => 50]);
        $member = $this->member($group, 500000);
        $this->member($group, 500000);
        $project = app(InvestorGroupService::class)->startGroup($group, Carbon::parse('2026-03-10'), $this->staff);
        $group->forceFill(['auto_cycle' => true])->save();

        if ($nextStarted) {
            Carbon::setTestNow('2026-05-10 10:00:00');
            $next = app(\App\Services\Investment\InvestorGroupCycleService::class)->advance($group->fresh(), Carbon::parse('2026-05-10'))['created'];
        } else {
            $project->update(['status' => 'closed']);
        }

        $project->refresh();
        ProjectCostItem::query()->create(['project_id' => $project->id, 'category' => 'landed_cost', 'label' => 'Goods', 'amount' => 1000000]);
        $settlement = app(SettlementService::class)->calculateAndSettle($project, 1100000, $this->staff->id, acknowledgeUnprovenCosts: true);
        app(SettlementService::class)->confirmSettlement($settlement, $this->staff->id);

        return [$group->fresh(), $member, $settlement->payouts()->where('investor_id', $member->investor_id)->firstOrFail()];
    }

    public function test_kept_profit_is_added_to_the_next_project_and_not_paid_out(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle();
        $profit = (float) $payout->profit_share_amount;
        $this->assertGreaterThan(0, $profit);

        $election = app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id);

        $this->assertSame($profit, (float) $election->reinvest_amount);
        $this->assertSame($member->id, $election->reinvestment_member_id);
        $this->assertSame(0.0, $payout->fresh()->payableAmount());
        $this->assertSame(500000 + $profit, $member->fresh()->keptProfit() + 500000);

        Carbon::setTestNow('2026-05-10 10:00:00');
        $result = app(\App\Services\Investment\InvestorGroupCycleService::class)->advance($group, Carbon::parse('2026-05-10'));

        $next = $result['created'];
        $this->assertNotNull($next);
        $this->assertSame(500000 + $profit, (float) $next->investments()->where('group_member_id', $member->id)->value('amount'), 'P2 starts with capital + kept profit');
    }

    public function test_a_partial_keep_pays_out_the_rest(): void
    {
        [, , $payout] = $this->settledGroupCycle();
        $profit = (float) $payout->profit_share_amount;
        $kept = round($profit / 2, 2);

        app(CycleElectionService::class)->recordElection($payout, 'partial_keep', $kept, null, $this->staff->id);

        $this->assertEqualsWithDelta($profit - $kept, $payout->fresh()->payableAmount(), 0.01);

        try {
            app(CycleElectionService::class)->recordElection(SettlementPayout::query()->whereKeyNot($payout->id)->firstOrFail(), 'partial_keep', 99999999, null, $this->staff->id);
            $this->fail('More than the profit was kept.');
        } catch (RuntimeException) {
        }
    }

    public function test_keeping_after_the_next_project_started_grows_its_copy_now(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle(nextStarted: true);
        $next = $group->projects()->where('sequence_in_group', 2)->firstOrFail();
        $before = (float) $next->investments()->where('group_member_id', $member->id)->value('amount');

        app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id);

        $this->assertEqualsWithDelta($before + (float) $payout->profit_share_amount, (float) $next->investments()->where('group_member_id', $member->id)->value('amount'), 0.001);
    }

    public function test_a_voided_settlement_can_be_brought_back_with_the_same_profit(): void
    {
        [$group, , $payout] = $this->settledGroupCycle();
        $settlement = $payout->settlement;
        $project = $settlement->project;
        $profit = (float) $settlement->net_profit;
        $service = app(SettlementService::class);

        $service->voidSettlement($settlement, 'Test: wrong figures entered', $this->staff->id);
        $project->refresh();
        $this->assertNull($project->settlement()->first());
        $this->assertNotNull($service->lastVoided($project));

        $restored = $service->restoreVoided($project, $this->staff->id);

        $this->assertSame('confirmed', $restored->status, 'it was confirmed before');
        $this->assertEqualsWithDelta($profit, (float) $restored->net_profit, 0.01);
        $this->assertSame(2, $restored->payouts()->count());
        $this->assertNull($service->lastVoided($project->refresh()), 'nothing left to bring back');
    }

    private function group(array $overrides = []): InvestorGroup
    {
        return InvestorGroup::query()->create(array_merge(['company_id' => $this->company->id], $overrides));
    }

    private function member(InvestorGroup $group, float $amount): InvestorGroupMember
    {
        return app(InvestorGroupService::class)->addMember(
            $group,
            Investor::query()->create(['company_id' => $this->company->id, 'name' => 'Member '.random_int(1000, 999999), 'phone' => '017'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT)]),
            ['amount' => $amount, 'payment_method' => 'bank', 'invested_at' => '2026-03-01'],
            $this->staff,
        );
    }
}
