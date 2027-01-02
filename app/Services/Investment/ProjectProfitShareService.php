<?php

namespace App\Services\Investment;

use App\Ims\Capital\GroupCapitalSync;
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

    /** The account of this project can be made or changed: nobody has been paid yet and the profit period is over (or it is already made). */
    public function canCalculate(InvestmentProject $project, ?Carbon $today = null): bool
    {
        $settlement = $project->settlement;

        if ($settlement) {
            return ! $settlement->hasPaidPayouts();
        }

        return $project->status === 'closed'
            || ($project->status === 'running' && $project->end_date !== null && $project->end_date->startOfDay()->lte(($today ?? now())->startOfDay()));
    }

    /**
     * The one account form (owner, 2026-12-15): saves the report's figures, and makes the
     * settlement from them. Run again before anyone is paid, it replaces the earlier one with
     * the new figures (a published one is published again, so investors see the right amounts).
     * A new account waits as a draft for a check, unless `$publish`.
     *
     * @param  array<string, mixed>  $report  machine_name, purchase_items, selling_amount, local_items
     */
    public function calculate(InvestmentProject $project, array $report, ?Carbon $settledOn, int $userId, bool $publish = false): ProjectSettlement
    {
        $this->assertEveryAmountHasDetails($report['purchase_items'] ?? [], $report['local_items'] ?? []);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($project, $report, $settledOn, $userId, $publish): ProjectSettlement {
            $project = InvestmentProject::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->canCalculate($project)) {
                throw new RuntimeException(__('The profit period of this project is not over yet, or someone has already been paid.'));
            }

            $wasPublished = false;

            if ($existing = $project->settlement) {
                $wasPublished = $existing->status === 'confirmed';
                $this->settlements->discardUnpaid($existing, 'Account changed from the account form', $userId, 'settlement_edited');
                $project->refresh();
            }

            \App\Models\ProjectProfitReport::query()->updateOrCreate(
                ['project_id' => $project->getKey()],
                [
                    'company_id' => $project->company_id,
                    'machine_name' => filled($report['machine_name'] ?? null) ? trim((string) $report['machine_name']) : null,
                    'purchase_items' => $this->cleanItems($report['purchase_items'] ?? []),
                    'selling_amount' => round((float) ($report['selling_amount'] ?? 0), 2),
                    'local_items' => $this->cleanItems($report['local_items'] ?? []),
                ],
            );

            if ($project->status !== 'closed') {
                $project->update(['status' => 'closed']);
            }

            $fromReport = app(ProfitShareReportService::class)->settlementInputs($project->refresh());
            $settlement = $this->settlements->calculateAndSettle($project, 0, $userId, manualNetProfit: $fromReport['net'] ?? 0.0, settledOn: $settledOn, fixedRatePerLac: $fromReport['rate'] ?? null);

            return ($publish || $wasPublished) ? $this->settlements->confirmSettlement($settlement, $userId) : $settlement;
        });
    }

    /**
     * A line without details is left out of the report, so an amount typed on
     * one would silently change the profit: it is refused instead.
     */
    public function assertEveryAmountHasDetails(?array ...$lists): void
    {
        foreach ($lists as $items) {
            foreach ($items ?? [] as $item) {
                if (is_array($item) && blank($item['label'] ?? null) && (float) ($item['amount'] ?? 0) != 0.0) {
                    throw new RuntimeException(__('Write the details of every line that has an amount.'));
                }
            }
        }
    }

    /** @return list<array{label: string, amount: float}> */
    public function cleanItems(?array $items): array
    {
        return collect($items ?? [])
            ->filter(fn (array $item): bool => filled($item['label'] ?? null))
            ->map(fn (array $item): array => ['label' => trim((string) $item['label']), 'amount' => round((float) ($item['amount'] ?? 0), 2)])
            ->values()->all();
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

            $this->settlements->assertChoicesAllowRedo($locked);
            $settledOn = $locked->settled_at;
            $before = $locked->only(['net_profit', 'investor_pool_amount', 'rate_per_lac']);

            $locked->payouts()->delete();
            $locked->channelPartnerPayouts()->delete();
            $locked->documents()->delete();
            $locked->delete();
            $project->forceFill(['status' => 'closed'])->saveQuietly();
            // A kept profit went with the old payouts: later projects are set back.
            app(GroupCapitalSync::class)->afterSettlementOf($project);

            $fresh = $this->settlements->calculateAndSettle($project->refresh(), 0, $userId, manualNetProfit: $fromReport['net'], settledOn: $settledOn, fixedRatePerLac: $fromReport['rate']);

            app(AuditLogService::class)->record('settlement_draft_reworked', $fresh, $before, $fresh->only(['net_profit', 'investor_pool_amount', 'rate_per_lac']) + ['old_settlement_id' => $draft->getKey()]);

            return $fresh;
        });

        return $this->settlements->confirmSettlement($settlement, $userId);
    }
}
