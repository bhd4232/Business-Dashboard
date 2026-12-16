<?php

namespace App\Services\Investment;

use App\Models\InvestmentProject;
use App\Models\ProjectSettlement;
use App\Services\AuditLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    /**
     * Owner (2026-12-13): "Confirm Settlement" opens the profit share report
     * first, so the figures can still be corrected. The draft is worked out
     * again from the (just saved) report, on the draft's own settlement date,
     * and confirmed. Only a draft with nothing paid; the split is
     * SettlementService's, as always.
     */
    public function confirmDraftFromReport(ProjectSettlement $draft, int $userId): ProjectSettlement
    {
        $settlement = DB::transaction(function () use ($draft, $userId): ProjectSettlement {
            $locked = ProjectSettlement::query()->whereKey($draft)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft' || $locked->hasPaidPayouts()) {
                throw new RuntimeException(__('Only a draft settlement can be confirmed.'));
            }

            $project = $locked->project()->lockForUpdate()->firstOrFail();
            $fromReport = app(ProfitShareReportService::class)->settlementInputs($project);

            if ($fromReport === null) {
                throw new RuntimeException(__('Save the profit share report first.'));
            }

            $settledOn = $locked->settled_at;
            $before = $locked->only(['net_profit', 'investor_pool_amount', 'rate_per_lac']);

            $locked->payouts()->delete();
            $locked->channelPartnerPayouts()->delete();
            $locked->documents()->delete();
            $locked->delete();
            $project->forceFill(['status' => 'closed'])->saveQuietly();

            $fresh = $this->settlements->calculateAndSettle($project->refresh(), 0, $userId, manualNetProfit: $fromReport['net'], settledOn: $settledOn, fixedRatePerLac: $fromReport['rate']);

            app(AuditLogService::class)->record('settlement_draft_reworked', $fresh, $before, $fresh->only(['net_profit', 'investor_pool_amount', 'rate_per_lac']) + ['old_settlement_id' => $draft->getKey()]);

            return $fresh;
        });

        return $this->settlements->confirmSettlement($settlement, $userId);
    }
}
