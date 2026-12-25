<?php

namespace App\Reports\Definitions;

use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Reports\Figures\PeriodBuckets;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\ReportService;
use App\Support\LocalTime;
use App\Support\ResellerPayoutExpenses;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ExpensesReport extends ReportDefinition
{
    /** @var array<string, Collection<int, object>> */
    private array $expenses = [];

    /** @var array<int, true>|null */
    private ?array $resellerPayouts = null;

    public function key(): string
    {
        return 'expenses';
    }

    public function title(): string
    {
        return __('Expense Report');
    }

    public function description(): string
    {
        return __('Expenses by category and account within the selected date range.');
    }

    public function group(): string
    {
        return self::GROUP_ACCOUNTS;
    }

    public function icon(): string
    {
        return 'heroicon-o-receipt-percent';
    }

    public function filename(): string
    {
        return 'expense-report';
    }

    public function emptyHeading(): string
    {
        return __('No expenses found');
    }

    public function metrics(ReportFilters $filters): array
    {
        $all = $this->expenses($filters);
        $business = $this->business($filters);
        $supplier = $all->filter(fn (object $expense): bool => $this->isSupplierExpense($expense));
        $spent = round((float) $business->sum('amount'), 2);
        $categories = $this->byCategory($filters);
        $biggest = $categories->first();

        $metrics = [
            ReportMetric::money('business', __('Business expenses'), $spent)
                ->icon('heroicon-o-receipt-percent')
                ->tone('warning')
                ->lead()
                ->sub(':count entries', ['count' => $business->count()])
                ->hint(__('What the business spent for itself. Money paid for a supplier (shipping, ads) is left out: it is settled in that supplier account.')),
            ReportMetric::money('supplier', __('Paid for suppliers'), round((float) $supplier->sum('amount'), 2))
                ->icon('heroicon-o-truck')
                ->tone('info')
                ->sub(':count entries', ['count' => $supplier->count()])
                ->hint(__('Shipping and ad costs paid on a supplier\'s behalf. They are deducted from what we owe the supplier, so they are not business expenses.')),
            ReportMetric::money('total', __('All expenses'), round((float) $all->sum('amount'), 2))
                ->icon('heroicon-o-banknotes')
                ->hint(__('Business expenses, supplier costs and resellers\' withdrawals together: all money paid out as expenses.')),
            ReportMetric::number('count', __('Expense entries'), $all->count())
                ->icon('heroicon-o-list-bullet'),
            ReportMetric::money('daily', __('Average per day'), round($spent / $this->days($filters), 2))
                ->icon('heroicon-o-calendar-days')
                ->hint(__('Business expenses divided by the days of the period, up to today.')),
        ];

        if (($resellers = $this->paidToResellers($filters)) > 0) {
            array_splice($metrics, 2, 0, [ReportMetric::money('resellers', __('Paid to resellers'), $resellers)
                ->icon('heroicon-o-user-group')
                ->tone('info')
                ->hint(__('Withdrawals of the resellers\' profit. That profit is already a cost of the orders that earned it, so it is not a business expense a second time.'))]);
        }

        if ($biggest !== null) {
            $metrics[] = ReportMetric::money('biggest_category', __('Biggest category'), $biggest['amount'])
                ->icon('heroicon-o-chart-pie')
                ->sub(':name · :share% of business expenses', ['name' => $biggest['name'], 'share' => $biggest['share']]);
        }

        return $metrics;
    }

    public function charts(ReportFilters $filters): array
    {
        $categories = $this->byCategory($filters);
        $shown = $categories->take(7);

        if ($categories->count() > 7) {
            $shown->push(['name' => __('Other categories'), 'amount' => round((float) $categories->skip(7)->sum('amount'), 2)]);
        }

        $buckets = new PeriodBuckets($filters->from, $filters->to);

        return [
            ReportChart::bar('categories', __('Business expenses by category'))
                ->labels($shown->pluck('name')->all())
                ->series(__('Amount'), $shown->pluck('amount')->all(), ReportChart::COLOR_BLUE)
                ->horizontal(),
            ReportChart::bar('trend', $buckets->step === 'month' ? __('Business expenses by month') : __('Business expenses by day'))
                ->labels($buckets->labels())
                ->series(__('Amount'), $buckets->sum($this->business($filters), 'expense_date'), ReportChart::COLOR_BLUE)
                ->overTime()
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        return [
            ReportBreakdown::make('category', __('Expenses by category'))
                ->columns([
                    ReportColumn::text('name', __('Category')),
                    ReportColumn::number('count', __('Entries'))->sum(),
                    ReportColumn::money('amount', __('Amount'))->sum(),
                    ReportColumn::percent('share', __('Share')),
                ])
                ->rows($this->byCategory($filters))
                ->hint(__('Business expenses only.'))
                ->bar('amount'),
            ReportBreakdown::make('account', __('Expenses by account'))
                ->columns([
                    ReportColumn::text('name', __('Account')),
                    ReportColumn::number('count', __('Entries'))->sum(),
                    ReportColumn::money('business', __('Business expenses'))->sum(),
                    ReportColumn::money('supplier', __('Paid for suppliers'))->sum(),
                    ...($this->paidToResellers($filters) > 0 ? [ReportColumn::money('resellers', __('Paid to resellers'))->sum()] : []),
                    ReportColumn::money('total', __('Total'))->sum(),
                ])
                ->rows($this->byAccount($filters))
                ->hint(__('All money paid out of each account: business expenses, supplier costs and resellers\' withdrawals together.'))
                ->bar('total'),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('expense', __('Expense'))->copyable(),
            ReportColumn::text('category', __('Category')),
            ReportColumn::text('account', __('Account')),
            ReportColumn::text('supplier', __('Paid for supplier')),
            ReportColumn::money('amount', __('Amount'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        $suppliers = Supplier::query()
            ->withTrashed()
            ->whereIn('id', $this->expenses($filters)->pluck('supplier_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        return app(ReportService::class)->expensesForExport($filters->from, $filters->to)
            ->map(fn (Expense $expense): array => [
                'date' => $expense->expense_date,
                'expense' => $expense->expense_number,
                'category' => $expense->category?->name,
                'account' => $expense->account?->name,
                'supplier' => $this->isSupplierExpense($expense)
                    ? implode(' · ', array_filter([
                        $suppliers[$expense->supplier_id] ?? null,
                        __(Expense::SUPPLIER_COST_TYPES[$expense->supplier_cost_type] ?? $expense->supplier_cost_type),
                    ]))
                    : null,
                'amount' => $expense->amount,
            ]);
    }

    public function screenSort(): ?array
    {
        return ['date', 'desc'];
    }

    /** @return Collection<int, object> every expense dated in the period */
    private function expenses(ReportFilters $filters): Collection
    {
        return $this->expenses[$filters->key()] ??= Expense::query()
            ->whereDate('expense_date', '>=', $filters->from->toDateString())
            ->whereDate('expense_date', '<=', $filters->to->toDateString())
            ->toBase()
            ->get(['id', 'amount', 'expense_date', 'expense_category_id', 'account_id', 'supplier_id', 'supplier_cost_type'])
            ->each(function (object $expense): void {
                $expense->reseller_payout = isset($this->resellerPayouts()[(int) $expense->id]);
            });
    }

    /** @return Collection<int, object> everything except what was paid for a supplier or as a reseller's profit (the same rule as the Sales report) */
    private function business(ReportFilters $filters): Collection
    {
        return $this->expenses($filters)->reject(fn (object $expense): bool => $this->isSupplierExpense($expense) || $expense->reseller_payout)->values();
    }

    /** @return array<int, true> the expenses that are a reseller's withdrawal */
    private function resellerPayouts(): array
    {
        return $this->resellerPayouts ??= ResellerPayoutExpenses::ids();
    }

    private function paidToResellers(ReportFilters $filters): float
    {
        return round((float) $this->expenses($filters)->filter(fn (object $expense): bool => (bool) $expense->reseller_payout)->sum('amount'), 2);
    }

    private function isSupplierExpense(object $expense): bool
    {
        return $expense->supplier_id !== null && filled($expense->supplier_cost_type);
    }

    /** @return Collection<int, array{name: string, count: int, amount: float, share: float}> business expenses, biggest first */
    private function byCategory(ReportFilters $filters): Collection
    {
        $business = $this->business($filters);
        $total = (float) $business->sum('amount');
        $names = ExpenseCategory::query()->withTrashed()
            ->whereIn('id', $business->pluck('expense_category_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        return $business
            ->groupBy(fn (object $expense): string => (string) ($names[$expense->expense_category_id] ?? __('No category')))
            ->map(fn (Collection $set, string|int $name): array => [
                'name' => (string) $name,
                'count' => $set->count(),
                'amount' => round((float) $set->sum('amount'), 2),
                'share' => $total > 0 ? round((float) $set->sum('amount') / $total * 100, 1) : 0.0,
            ])
            ->sortByDesc('amount')
            ->values();
    }

    /** @return Collection<int, array{name: string, count: int, business: float, supplier: float, resellers: float, total: float}> */
    private function byAccount(ReportFilters $filters): Collection
    {
        $all = $this->expenses($filters);
        $names = Account::query()->withTrashed()
            ->whereIn('id', $all->pluck('account_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        return $all
            ->groupBy(fn (object $expense): int => (int) $expense->account_id)
            ->map(function (Collection $set, int $account) use ($names): array {
                $supplier = round((float) $set->filter(fn (object $expense): bool => $this->isSupplierExpense($expense))->sum('amount'), 2);
                $resellers = round((float) $set->filter(fn (object $expense): bool => (bool) $expense->reseller_payout)->sum('amount'), 2);
                $total = round((float) $set->sum('amount'), 2);

                return [
                    'name' => (string) ($names[$account] ?? __('No account')),
                    'count' => $set->count(),
                    'business' => round($total - $supplier - $resellers, 2),
                    'supplier' => $supplier,
                    'resellers' => $resellers,
                    'total' => $total,
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /** Days of the period that have passed: a period that runs into the future is not averaged over it. */
    private function days(ReportFilters $filters): int
    {
        $from = Carbon::parse($filters->from->toDateString());
        $to = Carbon::parse(min($filters->to->toDateString(), LocalTime::today()));

        return max((int) $from->diffInDays($to) + 1, 1);
    }
}
