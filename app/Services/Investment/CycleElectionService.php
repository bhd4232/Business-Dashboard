<?php

namespace App\Services\Investment;

use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\SettlementPayout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Records what an investor chose to do with a settlement cycle's payout, and
 * -- for a (full or partial) reinvest -- creates the rollover Investment in
 * the chosen next project in the same transaction (v3 P2.4).
 *
 * New money never joins a running group (16_INVESTOR_GROUPS_PLAN.md): a
 * reinvest goes into an OPEN GROUP as a new member. An ungrouped project is
 * still accepted for investments that are not part of a group.
 */
class CycleElectionService
{
    public function recordElection(
        SettlementPayout $payout,
        string $election,
        ?float $reinvestAmount,
        InvestorGroup|InvestmentProject|null $nextProject,
        int $recordedByUserId,
    ): InvestorCycleElection {
        if ($payout->cycleElection()->exists()) {
            throw new RuntimeException('This payout already has a recorded election.');
        }

        if (in_array($election, InvestorCycleElection::KEEP_ELECTIONS, true)) {
            return $this->recordKeep($payout, $election, $reinvestAmount, $recordedByUserId);
        }

        if ($election !== 'withdraw' && ($batch = app(PayoutCompletionService::class)->liveBatchItem($payout)?->batch)) {
            throw new RuntimeException(__('This payout is in :batch. Take it out of the batch before recording a reinvest.', ['batch' => $batch->label()]));
        }

        if ($election !== 'withdraw' && $nextProject === null) {
            throw new RuntimeException(__('Choose an open group to reinvest into.'));
        }

        if ($election !== 'withdraw' && $nextProject instanceof InvestmentProject && $nextProject->group_id) {
            throw new RuntimeException(__('Reinvested money goes into an open group, not into a project of a group.'));
        }

        if ($election !== 'withdraw' && $nextProject instanceof InvestorGroup && ! $nextProject->isOpen()) {
            throw new RuntimeException(__('Reinvested money can go only into an open group.'));
        }

        $totalPayout = (float) $payout->total_payout;

        if ($election === 'reinvest') {
            $reinvestAmount = $totalPayout;
        }

        if ($election === 'partial_reinvest' && $reinvestAmount > $totalPayout) {
            throw new RuntimeException('The reinvested amount cannot exceed the total payout.');
        }

        return DB::transaction(function () use ($payout, $election, $reinvestAmount, $nextProject, $recordedByUserId): InvestorCycleElection {
            $reinvestmentId = null;
            $reinvestmentMemberId = null;

            if ($election !== 'withdraw') {
                $reinvestment = app(InvestmentTargets::class)->place($nextProject, $payout->investor, [
                    'amount' => $reinvestAmount,
                    'payment_method' => 'other',
                    'payment_reference' => "Reinvested from settlement payout #{$payout->id}",
                    'invested_at' => now()->toDateString(),
                ], User::query()->find($recordedByUserId));

                if ($reinvestment instanceof InvestorGroupMember) {
                    $reinvestmentMemberId = $reinvestment->getKey();
                } else {
                    $reinvestmentId = $reinvestment->getKey();
                }
            }

            return InvestorCycleElection::query()->create([
                'company_id' => $payout->company_id,
                'settlement_payout_id' => $payout->id,
                'election' => $election,
                'reinvest_amount' => $election === 'withdraw' ? null : $reinvestAmount,
                'next_project_id' => $nextProject instanceof InvestmentProject ? $nextProject->id : null,
                'next_group_id' => $nextProject instanceof InvestorGroup ? $nextProject->id : null,
                'reinvestment_id' => $reinvestmentId,
                'reinvestment_member_id' => $reinvestmentMemberId,
                'recorded_by' => $recordedByUserId,
            ]);
        });
    }

    /**
     * The investor keeps (all or part of) the profit in their own group (owner,
     * 2026-12-15). Nothing new is created: the kept amount joins the member's
     * capital, so it is in the next project's amount and keeps growing with it.
     * If the next project has already started, its copy of the member grows now.
     * The kept part is not paid out (`SettlementPayout::payableAmount()`).
     */
    private function recordKeep(SettlementPayout $payout, string $election, ?float $amount, int $recordedByUserId): InvestorCycleElection
    {
        if ($payout->payment_status !== 'pending') {
            throw new RuntimeException(__('This payout is already paid or already has a choice recorded.'));
        }

        if ($batch = app(PayoutCompletionService::class)->liveBatchItem($payout)?->batch) {
            throw new RuntimeException(__('This payout is in :batch. Take it out of the batch before recording a reinvest.', ['batch' => $batch->label()]));
        }

        $project = $payout->settlement?->project;
        $group = $project?->group;

        if (! $project || ! $group || ! $group->isRunning()) {
            throw new RuntimeException(__('Profit can be kept only in a running group.'));
        }

        $totalPayout = (float) $payout->profit_share_amount;
        $amount = $election === 'keep' ? $totalPayout : round((float) $amount, 2);

        if ($amount <= 0 || $amount > $totalPayout) {
            throw new RuntimeException(__('The amount kept cannot be more than the profit of the payout.'));
        }

        // The member whose deposit carries this investor's money in the project (the largest, when there are several).
        $row = Investment::query()
            ->where('project_id', $project->getKey())
            ->where('investor_id', $payout->investor_id)
            ->whereNotNull('group_member_id')
            ->orderByDesc('amount')
            ->first();

        if (! $row) {
            throw new RuntimeException(__('This investor has no member deposit in the group.'));
        }

        return DB::transaction(function () use ($payout, $election, $amount, $project, $group, $row, $recordedByUserId): InvestorCycleElection {
            $recorded = InvestorCycleElection::query()->create([
                'company_id' => $payout->company_id,
                'settlement_payout_id' => $payout->id,
                'election' => $election,
                'reinvest_amount' => $amount,
                'next_group_id' => $group->getKey(),
                'reinvestment_member_id' => $row->group_member_id,
                'recorded_by' => $recordedByUserId,
            ]);

            // The next project may have started before the profit was settled: its copy grows now.
            $next = $group->projects()
                ->where('sequence_in_group', '>', (int) $project->sequence_in_group)
                ->orderBy('sequence_in_group')->first();

            if ($next && in_array($next->status, ['open', 'running'], true) && ! $next->settlement()->exists()) {
                $copy = Investment::query()->where('project_id', $next->getKey())->where('group_member_id', $row->group_member_id)->first();
                $copy?->update(['amount' => round((float) $copy->amount + $amount, 2)]);
            }

            return $recorded;
        });
    }
}
