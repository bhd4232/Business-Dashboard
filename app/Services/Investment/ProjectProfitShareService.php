<?php

namespace App\Services\Investment;

use App\Models\InvestmentProject;
use App\Models\ProjectSettlement;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Owner (2026-11-23): once a project's profit period is over, its profit is
 * shared with every investor of the project in one click. This only chains the
 * existing steps (close, settle by hand-entered profit, confirm); the split is
 * worked out by `SettlementService`, never here.
 */
class ProjectProfitShareService
{
    public function __construct(protected SettlementService $settlements) {}

    /** The profit period is over and nothing has been shared yet. */
    public function canShare(InvestmentProject $project, ?Carbon $today = null): bool
    {
        if ($project->settlement()->exists() || $project->awaitsProfitReport()) {
            return false;
        }

        if ($project->status === 'closed') {
            return true;
        }

        return $project->status === 'running'
            && $project->end_date !== null
            && $project->end_date->startOfDay()->lte(($today ?? now())->startOfDay());
    }

    public function share(InvestmentProject $project, float $netProfit, int $userId, ?Carbon $settledOn = null): ProjectSettlement
    {
        if (! $this->canShare($project)) {
            throw new RuntimeException(__('The profit period of this project is not over yet, or its profit was already shared.'));
        }

        if ($project->status !== 'closed') {
            $project->update(['status' => 'closed']);
        }

        // Owner (2026-11-25): a project with a profit share report is settled from it (its net profit and whole-number rate per lakh).
        $fromReport = app(ProfitShareReportService::class)->settlementInputs($project->refresh());

        $settlement = $this->settlements->calculateAndSettle($project, 0, $userId, manualNetProfit: $fromReport['net'] ?? $netProfit, settledOn: $settledOn, fixedRatePerLac: $fromReport['rate'] ?? null);

        return $this->settlements->confirmSettlement($settlement, $userId);
    }
}
