<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectSettlements\Pages\ViewProjectSettlement;
use App\Filament\Resources\ProjectSettlements\RelationManagers\PayoutsRelationManager;
use App\Filament\Ims\Office\Pages\SettlementCheck;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentWithdrawalNotice;
use App\Models\Investor;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\ProjectCostItem;
use App\Models\ProjectSettlement;
use App\Models\SettlementPayout;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\Investment\CycleElectionService;
use App\Services\Investment\InvestorGroupCycleService;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\PayoutCompletionService;
use App\Services\Investment\ProjectProfitShareService;
use App\Services\Investment\SettlementAudit;
use App\Services\Investment\SettlementService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Owner (2027-01-02, "check that settlements really work"): the ways a
 * settlement could pay the wrong amount, lose money or count it twice.
 */
class SettlementSafetyTest extends TestCase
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

    private const GOODS = ['purchase_items' => [['label' => 'Goods', 'amount' => 1000000]], 'selling_amount' => 1100000, 'local_items' => []];

    public function test_a_leaver_gets_the_principal_even_when_the_account_is_made_before_the_next_project(): void
    {
        $group = $this->group(['receiving_fund_source_id' => $this->fundSource->id, 'payout_fund_source_id' => $this->fundSource->id, 'investor_share_percent' => 40, 'channel_partner_share_percent' => 10, 'company_share_percent' => 50]);
        $member = $this->member($group, 500000);
        $this->member($group, 500000);
        $project = app(InvestorGroupService::class)->startGroup($group, Carbon::parse('2026-03-10'), $this->staff);
        InvestmentWithdrawalNotice::query()->create(['company_id' => $this->company->id, 'group_id' => $group->id, 'investor_id' => $member->investor_id, 'noticed_at' => '2026-03-11', 'effective_at' => '2026-05-09', 'status' => 'pending']);
        Carbon::setTestNow('2026-05-10 09:00:00');

        app(ProjectProfitShareService::class)->calculate($project->refresh(), self::GOODS, null, $this->staff->id, publish: true);

        $payout = SettlementPayout::query()->where('investor_id', $member->investor_id)->firstOrFail();
        $this->assertSame(500000.0, (float) $payout->principal_returned_amount);
        $this->assertSame(500000.0 + (float) $payout->profit_share_amount, (float) $payout->total_payout);
        $this->assertSame(InvestorGroupMember::STATUS_WITHDRAWN, $member->fresh()->status);

        app(InvestorGroupCycleService::class)->advance($group->fresh(), Carbon::parse('2026-05-10'));
        $next = $group->projects()->where('sequence_in_group', 2)->first();
        $this->assertSame(0, $next?->investments()->where('group_member_id', $member->id)->count() ?? 0, 'A leaver is not copied into the next project.');
    }

    public function test_a_leaver_cannot_keep_profit_in_the_group(): void
    {
        [, $member, $payout] = $this->settledGroupCycle();
        $member->fresh()->update(['status' => InvestorGroupMember::STATUS_WITHDRAWN, 'leaves_after_sequence' => 1, 'withdrawn_at' => '2026-05-10']);

        $this->refused(fn () => app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id));

        $this->assertSame((float) $payout->total_payout, $payout->fresh()->payableAmount());
    }

    public function test_an_amount_without_details_is_refused_instead_of_dropped(): void
    {
        [, , $payout] = $this->settledGroupCycle();
        $report = self::GOODS;
        $report['purchase_items'][] = ['label' => '', 'amount' => 50000];

        $this->refused(fn () => app(ProjectProfitShareService::class)->calculate($payout->settlement->project, $report, null, $this->staff->id));

        $this->assertNotNull($payout->fresh(), 'The earlier account stays as it was.');
    }

    public function test_an_account_with_a_reinvested_payout_cannot_be_made_again(): void
    {
        [, , $payout] = $this->settledGroupCycle();
        $open = $this->group(['receiving_fund_source_id' => $this->fundSource->id]);
        app(CycleElectionService::class)->recordElection($payout, 'reinvest', null, $open, $this->staff->id);
        $this->assertSame(0.0, $payout->fresh()->amountToSend(), 'Nothing is sent: it was reinvested.');
        $project = $payout->settlement->project;

        $this->refused(fn () => app(ProjectProfitShareService::class)->calculate($project, self::GOODS, null, $this->staff->id));
        $this->refused(fn () => app(SettlementService::class)->discardUnpaid($payout->settlement->fresh(), 'wrong figures typed', $this->staff->id));
        $this->assertSame(1, InvestorCycleElection::query()->count());

        // Once the choice is undone and the deposit removed, the account can be made again.
        app(CycleElectionService::class)->undo($payout);
        app(ProjectProfitShareService::class)->calculate($project->fresh(), self::GOODS, null, $this->staff->id);
    }

    public function test_undoing_a_keep_takes_the_money_out_of_the_running_project_again(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle(nextStarted: true);
        $next = $group->projects()->where('sequence_in_group', 2)->firstOrFail();
        app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id);

        Livewire::test(PayoutsRelationManager::class, ['ownerRecord' => $payout->settlement->fresh(), 'pageClass' => ViewProjectSettlement::class])
            ->callTableAction('deleteElection', $payout->fresh());

        $this->assertSame(500000.0, (float) $next->investments()->where('group_member_id', $member->id)->value('amount'));
        $this->assertSame((float) $payout->total_payout, $payout->fresh()->payableAmount());
        $this->assertSame(0.0, $member->fresh()->keptProfit());
    }

    public function test_kept_profit_reaches_the_running_project_when_the_one_in_between_is_closed(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle(nextStarted: true);
        Carbon::setTestNow('2026-07-10 10:00:00');
        app(InvestorGroupCycleService::class)->advance($group->fresh(), Carbon::parse('2026-07-10'));
        $amount = fn (int $sequence): float => (float) $group->projects()->where('sequence_in_group', $sequence)->firstOrFail()->investments()->where('group_member_id', $member->id)->value('amount');

        app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id);

        $this->assertSame(500000.0, $amount(2), 'A closed project keeps the capital it ran with.');
        $this->assertSame(500000.0 + (float) $payout->profit_share_amount, $amount(3));
    }

    public function test_kept_profit_chosen_on_a_draft_leaves_the_running_project_when_the_account_is_made_again(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle(nextStarted: true);
        $project = $payout->settlement->project;
        $running = fn (): float => (float) $group->projects()->where('sequence_in_group', 2)->firstOrFail()
            ->investments()->where('group_member_id', $member->id)->firstOrFail()->amount;
        app(SettlementService::class)->discardUnpaid($payout->settlement, 'wrong figures typed', $this->staff->id);
        $account = app(ProjectProfitShareService::class);
        $keepOnDraft = function (ProjectSettlement $draft) use ($member, $running): void {
            app(CycleElectionService::class)->recordElection($draft->payouts()->where('investor_id', $member->investor_id)->firstOrFail(), 'keep', null, null, $this->staff->id);
            $this->assertGreaterThan(500000.0, $running());
        };

        $keepOnDraft($account->calculate($project->fresh(), self::GOODS, null, $this->staff->id));
        $draft = $account->calculate($project->fresh(), self::GOODS, null, $this->staff->id);
        $this->assertSame(500000.0, $running(), '"Change the account" takes the kept profit out again.');

        $keepOnDraft($draft);
        $account->confirmDraftFromReport($draft->fresh(), $this->staff->id);
        $this->assertSame(500000.0, $running(), 'So does confirming the draft from the report.');
    }

    public function test_a_payout_is_booked_once_even_from_a_stale_screen(): void
    {
        [, , $payout] = $this->settledGroupCycle();
        $stale = SettlementPayout::query()->findOrFail($payout->id);
        $completion = app(PayoutCompletionService::class);
        $completion->markPaid($payout, $this->staff);

        $this->refused(fn () => $completion->markPaid($stale, $this->staff));

        $this->assertSame(1, Voucher::query()->where('transaction_type', 'investor_payout')->count());
    }

    public function test_kept_profit_is_not_counted_as_due_or_as_paid_to_the_investor(): void
    {
        [, , $payout] = $this->settledGroupCycle();
        $figures = app(\App\Ims\Office\OfficeFigures::class);
        $before = $figures->payoutsDue();

        app(CycleElectionService::class)->recordElection($payout, 'keep', null, null, $this->staff->id);

        $this->assertEqualsWithDelta($before - (float) $payout->profit_share_amount, $figures->payoutsDue(), 0.01);
    }

    public function test_the_check_finds_nothing_in_books_that_add_up(): void
    {
        [, , $payout] = $this->settledGroupCycle(nextStarted: true);
        app(PayoutCompletionService::class)->markPaid($payout, $this->staff);
        app(CycleElectionService::class)->recordElection(SettlementPayout::query()->whereKeyNot($payout->id)->firstOrFail(), 'keep', null, null, $this->staff->id);

        $this->assertSame([], app(SettlementAudit::class)->findings()->all());
    }

    public function test_the_check_finds_each_kind_of_record_that_does_not_add_up(): void
    {
        [$group, $member, $payout] = $this->settledGroupCycle(nextStarted: true);
        app(PayoutCompletionService::class)->markPaid($payout, $this->staff);
        // What the old faults left behind: a leaver with no principal back, a voucher no payout points to,
        // a payout total that is not the investors' share, and more capital counted than the member has.
        $member->fresh()->update(['status' => InvestorGroupMember::STATUS_WITHDRAWN, 'leaves_after_sequence' => 1, 'withdrawn_at' => '2026-05-10']);
        $payout->forceFill(['voucher_id' => null])->saveQuietly();
        SettlementPayout::query()->whereKeyNot($payout->id)->firstOrFail()->forceFill(['profit_share_amount' => 99000])->saveQuietly();
        $next = $group->projects()->where('sequence_in_group', 2)->firstOrFail();
        $next->investments()->where('group_member_id', '!=', $member->id)->firstOrFail()->forceFill(['amount' => 540000])->saveQuietly();

        $findings = app(SettlementAudit::class)->findings();

        $this->assertEqualsCanonicalizing(
            [SettlementAudit::LEAVER_NOT_REPAID, SettlementAudit::SHARE_MISMATCH, SettlementAudit::EXTRA_CAPITAL, SettlementAudit::UNLINKED_VOUCHER],
            $findings->pluck('kind')->unique()->values()->all(),
        );
        $this->assertSame(500000.0, $findings->firstWhere('kind', SettlementAudit::LEAVER_NOT_REPAID)['amount']);

        Filament::setCurrentPanel(Filament::getPanel('office'));
        $this->company->forceFill(['ims_enabled' => true, 'ims_domain' => 'ims-check.test'])->save();
        Livewire::test(SettlementCheck::class)->assertOk()->assertSee(SettlementAudit::label(SettlementAudit::LEAVER_NOT_REPAID));
    }

    private function refused(\Closure $attempt): void
    {
        try {
            $attempt();
        } catch (RuntimeException|ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('It was accepted, but had to be refused.');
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
