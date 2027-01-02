<?php

namespace App\Services\Investment;

use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\InvestorBankAccount;
use App\Models\ProjectProfitReport;
use App\Models\SettlementPayout;
use App\Support\ImsNumbers;
use Illuminate\Support\Collection;

/**
 * Owner (2026-11-25): one profit share report per (group) project, the same for every
 * investor; only each investor's own line differs (lakhs × rate per lakh).
 *
 *   gross  = selling − purchase total        net = gross − local BD expenses
 *   pool   = net × investor %                (a loss gives no profit, and no capital is cut)
 *   rate   = round(pool ÷ (purchase total ÷ 1,00,000))   always a whole number
 *   line   = investor's lakhs × rate
 */
class ProfitShareReportService
{
    /** @return array<string, mixed> */
    public function figures(InvestmentProject $project, ProjectProfitReport $report): array
    {
        $purchase = $this->sum($report->purchase_items);
        $local = $this->sum($report->local_items);
        $selling = round((float) $report->selling_amount, 2);
        $gross = round($selling - $purchase, 2);
        $net = round($gross - $local, 2);
        $percent = (float) $project->investor_share_percent;
        $pool = $net > 0 ? round($net * $percent / 100, 2) : 0.0;
        $rate = ($net > 0 && $purchase > 0) ? (int) round($pool / ($purchase / 100000)) : 0;
        $days = (int) ($project->trade_cycle_days ?: 60);

        return [
            'purchase_total' => $purchase,
            'selling' => $selling,
            'gross' => $gross,
            'gross_percent' => $purchase > 0 ? round($gross / $purchase * 100, 2) : 0.0,
            'local_total' => $local,
            'net' => $net,
            'net_percent' => $purchase > 0 ? round($net / $purchase * 100, 2) : 0.0,
            'loss' => $net < 0 ? round(-$net, 2) : 0.0,
            'investor_percent' => $percent,
            'pool' => $pool,
            'pool_percent' => $purchase > 0 ? round($pool / $purchase * 100, 2) : 0.0,
            'cycle_days' => $days,
            'yearly_percent' => $purchase > 0 ? round($pool / $purchase * (360 / $days) * 100, 2) : 0.0,
            'rate_per_lac' => $rate,
        ];
    }

    /**
     * The rate per lakh comes from the purchase total, but is paid on the invested
     * money. When the two differ, the investors get more or less than their share:
     * this is what to warn about before the account is saved. Null when they agree
     * (a difference of rounding only).
     *
     * @param  array<string, mixed>  $figures  as `figures()` returns them
     */
    public function shareGapWarning(InvestmentProject $project, array $figures): ?string
    {
        if ($figures['pool'] <= 0) {
            return null;
        }

        $lines = $this->lines($project, (int) $figures['rate_per_lac']);
        $total = round((float) $lines->sum('profit'), 2);
        $capital = round((float) $lines->sum('amount'), 2);

        if ($capital <= 0 || abs($total - $figures['pool']) <= max(1.0, $capital / 100000)) {
            return null;
        }

        return __('Check: the investors would get :total in total, but their share is :pool. The invested money (:capital) is not the same as the purchase total (:purchase).', [
            'total' => ImsNumbers::money($total),
            'pool' => ImsNumbers::money($figures['pool']),
            'capital' => ImsNumbers::money($capital),
            'purchase' => ImsNumbers::money($figures['purchase_total']),
        ]);
    }

    /**
     * Saves the typed report of a project (the web form and the IMS app both
     * call this). `$data` is already cleaned: lines without details dropped.
     *
     * @param  array{machine_name: ?string, purchase_items: list<array{label: string, amount: float}>, selling_amount: float, local_items: list<array{label: string, amount: float}>}  $data
     */
    public function save(InvestmentProject $project, array $data): ProjectProfitReport
    {
        $report = ProjectProfitReport::query()->updateOrCreate(
            ['project_id' => $project->getKey()],
            ['company_id' => $project->company_id, ...$data],
        );

        $project->unsetRelation('profitReport');

        return $report;
    }

    /** What a settlement of this project takes from the report (a loss is carried as a negative net and pays no profit). @return array{net: float, rate: int}|null */
    public function settlementInputs(InvestmentProject $project): ?array
    {
        $report = $project->profitReport;

        if ($report === null) {
            return null;
        }

        $figures = $this->figures($project, $report);

        return ['net' => $figures['net'], 'rate' => $figures['rate_per_lac']];
    }

    /**
     * One line per investor of the project. With `$onlyInvestorId` only that investor's line comes back.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function lines(InvestmentProject $project, int $rate, ?int $onlyInvestorId = null): Collection
    {
        // A joint investment (owner 2026-11-28) is one line under the main investor, who is paid; the joint
        // investor's own report is that same line.
        $investments = $project->investments()->active()->with(['investor.bankAccounts', 'coInvestor'])
            ->when($onlyInvestorId, fn ($query) => $query->where(fn ($query) => $query
                ->where('investor_id', $onlyInvestorId)
                ->orWhere('co_investor_id', $onlyInvestorId)))
            ->get()
            ->groupBy('investor_id');

        $payouts = SettlementPayout::query()
            ->whereHas('settlement', fn ($query) => $query->where('project_id', $project->getKey()))
            ->whereIn('investor_id', $investments->keys())
            ->get()->keyBy('investor_id');

        return $investments->map(function (Collection $rows, $investorId) use ($rate, $payouts): array {
            $investor = $rows->first()->investor;
            $amount = round((float) $rows->sum('amount'), 2);
            $lakhs = round($amount / 100000, 4);
            $payout = $payouts->get($investorId);
            $bank = $investor->bankAccounts->firstWhere('type', 'bank') ?? $investor->bankAccounts->first();

            return [
                'investor_id' => (int) $investorId,
                'name' => collect([$investor->reportName(), ...$rows->map(fn (Investment $row): ?string => $row->coInvestor?->reportName())->filter()->unique()->values()->all()])->implode(' & '),
                'amount' => $amount,
                'lakhs' => $lakhs,
                'profit' => round($lakhs * $rate, 2),
                'bank' => $this->bankLine($payout, $bank),
                'paid_on' => $payout?->payment_status === 'paid' ? $payout->paid_at : null,
            ];
        })->sortBy('name')->values();
    }

    /** `Project-01, NOV-2026, INV-GROUP-Sep-10/26-20-4`: project no., end month, group start, total lakhs, investors. */
    public function headline(InvestmentProject $project): string
    {
        $invested = $project->investments()->active();
        $total = round((float) (clone $invested)->sum('amount') / 100000, 2);
        $members = (clone $invested)->distinct()->count('investor_id');
        $start = $project->group?->running_since ?? $project->start_date;
        $end = $project->end_date ?? $project->start_date;

        return sprintf(
            'Project-%02d, %s, INV-GROUP-%s-%s-%d',
            (int) ($project->sequence_in_group ?: 1),
            $end ? strtoupper($end->format('M-Y')) : '',
            $start ? $start->format('M-d/y') : '',
            rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.'),
            $members,
        );
    }

    private function bankLine(?SettlementPayout $payout, ?InvestorBankAccount $bank): ?string
    {
        if ($payout && ($payout->recipient_bank_name || $payout->recipient_account_number)) {
            return collect([$payout->recipient_bank_name, $payout->recipient_branch, $payout->recipient_account_number ? 'AC- '.$payout->recipient_account_number : null])->filter()->implode(', ');
        }

        if ($bank === null) {
            return null;
        }

        $number = $bank->account_number ?: $bank->mfs_number;

        return collect([$bank->bank_name ?: $bank->mfs_provider, $bank->branch_name, $number ? 'AC- '.$number : null])->filter()->implode(', ') ?: null;
    }

    /** @param  array<int, array{label?: string, amount?: mixed}>|null  $items */
    private function sum(?array $items): float
    {
        return round(collect($items ?? [])->sum(fn (array $item): float => (float) ($item['amount'] ?? 0)), 2);
    }
}
