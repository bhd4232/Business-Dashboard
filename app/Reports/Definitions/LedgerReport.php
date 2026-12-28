<?php

namespace App\Reports\Definitions;

use App\Models\Account;
use App\Models\TransactionLedger;
use App\Reports\Figures\PeriodBuckets;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\ReportService;
use Illuminate\Support\Collection;

class LedgerReport extends ReportDefinition
{
    /** A transfer between two of the business's own accounts books money out of one and into the other. */
    private const TRANSFER = 'fund_transfer';

    /** @var array<string, Collection<int, object>> */
    private array $entries = [];

    public function key(): string
    {
        return 'ledger';
    }

    public function title(): string
    {
        return __('Account Transaction Report');
    }

    public function description(): string
    {
        return __('Account ledger inflows and outflows by date range.');
    }

    public function group(): string
    {
        return self::GROUP_ACCOUNTS;
    }

    public function icon(): string
    {
        return 'heroicon-o-banknotes';
    }

    public function filename(): string
    {
        return 'account-transaction-report';
    }

    public function emptyHeading(): string
    {
        return __('No transactions found');
    }

    public function metrics(ReportFilters $filters): array
    {
        $entries = $this->entries($filters);
        $moving = $this->moving($filters);
        $in = $this->total($moving, 'in');
        $out = $this->total($moving, 'out');
        $net = round($in - $out, 2);
        $transfers = $entries->where('type', self::TRANSFER);

        return [
            ReportMetric::money('money_in', __('Money in'), $in)
                ->icon('heroicon-o-arrow-down-tray')
                ->tone('success')
                ->sub(':count entries', ['count' => $moving->where('direction', 'in')->count()])
                ->hint(__('Money received into any account in the period. Transfers between your own accounts are not counted.')),
            ReportMetric::money('money_out', __('Money out'), $out)
                ->icon('heroicon-o-arrow-up-tray')
                ->tone('danger')
                ->sub(':count entries', ['count' => $moving->where('direction', 'out')->count()])
                ->hint(__('Money paid out of any account in the period, transfer charges included. Transfers between your own accounts are not counted.')),
            ReportMetric::money('net', $net >= 0 ? __('Net money in') : __('Net money out'), abs($net))
                ->icon($net >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->tone($net >= 0 ? 'success' : 'danger')
                ->lead()
                ->hint(__('Money in minus money out. It is a change in cash, not a profit.')),
            ReportMetric::money('transfers', __('Moved between accounts'), $this->total($transfers, 'out'))
                ->icon('heroicon-o-arrows-right-left')
                ->tone('info')
                ->hint(__('Fund transfers between your own accounts. Only the transfer charge counts as money out.')),
        ];
    }

    public function charts(ReportFilters $filters): array
    {
        $moving = $this->moving($filters);
        $buckets = new PeriodBuckets($filters->from, $filters->to);

        return [
            ReportChart::bar('flow', $buckets->step === 'month' ? __('Money in and out by month') : __('Money in and out by day'))
                ->labels($buckets->labels())
                ->series(__('Money in'), $buckets->sum($moving->where('direction', 'in'), 'transaction_date'), ReportChart::COLOR_BLUE)
                ->series(__('Money out'), $buckets->sum($moving->where('direction', 'out'), 'transaction_date'), ReportChart::COLOR_ORANGE)
                ->overTime()
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        return [
            ReportBreakdown::make('account', __('Money by account'))
                ->columns([
                    ReportColumn::text('name', __('Account')),
                    ReportColumn::money('in', __('Money in'))->sum(),
                    ReportColumn::money('out', __('Money out'))->sum(),
                    ReportColumn::money('transfers', __('Transfers'))->sum()->signed(),
                    ReportColumn::money('change', __('Balance change'))->sum()->signed(),
                ])
                ->rows($this->byAccount($filters))
                ->hint(__('Balance change = money in minus money out, plus transfers received and minus transfers sent.'))
                ->wide(),
            ReportBreakdown::make('type', __('Money by type'))
                ->columns([
                    ReportColumn::text('name', __('Type')),
                    ReportColumn::number('count', __('Entries'))->sum(),
                    ReportColumn::money('in', __('Money in'))->sum(),
                    ReportColumn::money('out', __('Money out'))->sum(),
                ])
                ->rows($this->byType($filters))
                ->hint(__('Transfers between your own accounts are left out; their charges are listed.'))
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('account', __('Account')),
            ReportColumn::text('type', __('Type')),
            ReportColumn::badge('direction', __('Direction'))->colors(['in' => 'success', 'out' => 'danger']),
            ReportColumn::money('amount', __('Amount')),
            ReportColumn::text('note', __('Note'))->wrap(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return app(ReportService::class)->ledgerForExport($filters->from, $filters->to)
            ->map(fn (TransactionLedger $entry): array => [
                'date' => $entry->transaction_date,
                'account' => $entry->account?->name,
                'type' => $this->typeLabel($entry->type),
                'direction' => $entry->direction,
                'amount' => $entry->amount,
                'note' => $entry->note,
            ]);
    }

    public function screenSort(): ?array
    {
        return ['date', 'desc'];
    }

    /** @return Collection<int, object> every ledger entry dated in the period */
    private function entries(ReportFilters $filters): Collection
    {
        return $this->entries[$filters->key()] ??= TransactionLedger::query()
            ->whereDate('transaction_date', '>=', $filters->from->toDateString())
            ->whereDate('transaction_date', '<=', $filters->to->toDateString())
            ->toBase()
            ->get(['account_id', 'type', 'direction', 'amount', 'transaction_date']);
    }

    /** @return Collection<int, object> money that really came in or went out: transfers between own accounts left out */
    private function moving(ReportFilters $filters): Collection
    {
        return $this->entries($filters)->reject(fn (object $entry): bool => $entry->type === self::TRANSFER)->values();
    }

    /** @param  Collection<int, object>  $entries */
    private function total(Collection $entries, string $direction): float
    {
        return round((float) $entries->where('direction', $direction)->sum('amount'), 2);
    }

    private function typeLabel(string $type): string
    {
        return __(TransactionLedger::TYPES[$type] ?? (string) str($type)->headline());
    }

    /** @return Collection<int, array{name: string, in: float, out: float, transfers: float, change: float}> */
    private function byAccount(ReportFilters $filters): Collection
    {
        $entries = $this->entries($filters);
        $names = Account::query()->withTrashed()
            ->whereIn('id', $entries->pluck('account_id')->unique()->all())
            ->pluck('name', 'id');

        return $entries
            ->groupBy('account_id')
            ->map(function (Collection $set, int|string $account) use ($names): array {
                [$transfers, $moving] = $set->partition(fn (object $entry): bool => $entry->type === self::TRANSFER);
                $in = $this->total($moving, 'in');
                $out = $this->total($moving, 'out');
                $net = round($this->total($transfers, 'in') - $this->total($transfers, 'out'), 2);

                return [
                    'name' => (string) ($names[$account] ?? __('No account')),
                    'in' => $in,
                    'out' => $out,
                    'transfers' => $net,
                    'change' => round($in - $out + $net, 2),
                ];
            })
            ->sortByDesc('in')
            ->values();
    }

    /** @return Collection<int, array{name: string, count: int, in: float, out: float}> */
    private function byType(ReportFilters $filters): Collection
    {
        return $this->moving($filters)
            ->groupBy('type')
            ->map(fn (Collection $set, string $type): array => [
                'name' => $this->typeLabel($type),
                'count' => $set->count(),
                'in' => $this->total($set, 'in'),
                'out' => $this->total($set, 'out'),
            ])
            ->sortByDesc(fn (array $row): float => $row['in'] + $row['out'])
            ->values();
    }
}
