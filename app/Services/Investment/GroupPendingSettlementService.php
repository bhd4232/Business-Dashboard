<?php

namespace App\Services\Investment;

use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Models\ProjectSettlement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner (2026-11-24): a group's older 2-month projects were never settled. Staff
 * enter each cycle's net profit, and every project gets a DRAFT settlement dated
 * on the day its cycle ended. Nothing is paid until each draft is checked and
 * confirmed ("Confirm Settlement"). The split itself is `SettlementService`'s.
 */
class GroupPendingSettlementService
{
    public function __construct(protected SettlementService $settlements) {}

    /**
     * Projects of the group whose cycle is over and that have no settlement yet, oldest first.
     *
     * @return Collection<int, InvestmentProject>
     */
    public function candidates(?InvestorGroup $group = null, ?Carbon $today = null): Collection
    {
        $today = ($today ?? now())->startOfDay();

        return ($group ? $group->projects() : InvestmentProject::query())
            ->whereDoesntHave('settlement')
            // A group project is settled only after its profit share report is saved.
            ->where(fn ($query) => $query->whereNull('group_id')->orWhereHas('profitReport'))
            ->whereIn('status', ['running', 'closed'])
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<=', $today->toDateString())
            ->orderBy('start_date')->orderBy('sequence_in_group')
            ->get();
    }

    /**
     * @param  array<int|string, mixed>  $profits  project id => net profit (blank = leave this project for later)
     * @return Collection<int, ProjectSettlement> the draft settlements made
     */
    public function prepare(?InvestorGroup $group, array $profits, int $userId, ?Carbon $today = null, bool $confirm = false): Collection
    {
        $projects = $this->candidates($group, $today)->keyBy('id');
        // (older → newer, so a group's cycles are settled in order)

        $entered = collect($profits)
            ->filter(fn ($value, $id): bool => $value !== null && $value !== '' && $projects->has((int) $id))
            ->map(fn ($value): float => round((float) $value, 2));

        if ($entered->isEmpty()) {
            throw ValidationException::withMessages(['profits' => __('Enter the profit of at least one project.')]);
        }

        if ($entered->contains(fn (float $value): bool => $value < 0)) {
            throw ValidationException::withMessages(['profits' => __('The profit to pay out cannot be negative. Settle a loss from the sales revenue.')]);
        }

        return DB::transaction(function () use ($entered, $projects, $userId, $confirm): Collection {
            return $entered->map(function (float $profit, $id) use ($projects, $userId, $confirm): ProjectSettlement {
                $project = $projects[(int) $id];

                if ($project->status !== 'closed') {
                    $project->update(['status' => 'closed']);
                }

                // A project with a profit share report is settled from the report, not from the typed figure.
                $fromReport = app(ProfitShareReportService::class)->settlementInputs($project->refresh());

                $settlement = $this->settlements->calculateAndSettle(
                    $project,
                    0,
                    $userId,
                    manualNetProfit: $fromReport['net'] ?? $profit,
                    settledOn: $project->end_date,
                    fixedRatePerLac: $fromReport['rate'] ?? null,
                );

                // One click: confirmed straight away instead of waiting as a draft.
                return $confirm ? $this->settlements->confirmSettlement($settlement, $userId) : $settlement;
            })->values();
        });
    }

    /**
     * Confirm every checked draft in order. A draft that fails stays a draft.
     *
     * @param  iterable<ProjectSettlement>  $drafts
     * @return array{confirmed: int, skipped: int}
     */
    public function confirmMany(iterable $drafts, int $userId): array
    {
        $confirmed = 0;
        $skipped = 0;

        foreach ($drafts as $draft) {
            if ($draft->status !== 'draft') {
                $skipped++;

                continue;
            }

            $this->settlements->confirmSettlement($draft, $userId);
            $confirmed++;
        }

        return ['confirmed' => $confirmed, 'skipped' => $skipped];
    }
}
