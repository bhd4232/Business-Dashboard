<?php

namespace App\Reports\Definitions;

use App\Models\Account;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Reports\Figures\PeriodBuckets;
use App\Reports\Figures\ProfitStatement;
use App\Reports\Figures\PurchaseFigures;
use App\Reports\Figures\SalesCharts;
use App\Reports\Figures\SalesFigures;
use App\Reports\Figures\StockFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use App\Services\AccountBalanceService;
use App\Services\CompanyContext;
use App\Services\ReportService;
use Illuminate\Support\Collection;

/**
 * The whole business of a period on one page: sales, costs, expenses, loss and net profit, what was bought,
 * money in and out, and what is owed, in stock and coming right now. The day by day list is the detail.
 */
class BusinessSummaryReport extends ReportDefinition
{
    /** @var array<string, SalesFigures> */
    private array $sales = [];

    /** @var array<string, PurchaseFigures> */
    private array $purchases = [];

    /** @var array<string, Collection<int, object>> */
    private array $ledger = [];

    public function key(): string
    {
        return 'summary';
    }

    public function title(): string
    {
        return __('Business summary');
    }

    public function description(): string
    {
        return __('Sales, costs, profit, purchases and money of the chosen period, with what is owed and in stock now.');
    }

    public function group(): string
    {
        return self::GROUP_OVERVIEW;
    }

    public function icon(): string
    {
        return 'heroicon-o-squares-2x2';
    }

    public function filename(): string
    {
        return 'business-summary';
    }

    public function emptyHeading(): string
    {
        return __('No data found');
    }

    public function metrics(ReportFilters $filters): array
    {
        $totals = $this->salesFigures($filters)->totals();
        $canSeeCost = User::currentCanSeeCostPrice();
        $moving = $this->money($filters);
        $in = round((float) $moving->where('direction', 'in')->sum('amount'), 2);
        $out = round((float) $moving->where('direction', 'out')->sum('amount'), 2);

        $metrics = [
            ReportMetric::money('sales', __('Sales'), $totals['sales'])
                ->icon('heroicon-o-shopping-bag')
                ->tone('primary')
                ->sub(':count orders', ['count' => $totals['orders']])
                ->url(ReportLinks::report('sales', $filters)),
        ];

        if ($canSeeCost) {
            $metrics[] = ReportMetric::money('net_profit', $totals['net_profit'] >= 0 ? __('Net profit') : __('Net loss'), abs($totals['net_profit']))
                ->icon($totals['net_profit'] >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->tone($totals['net_profit'] >= 0 ? 'success' : 'danger')
                ->lead()
                ->sub('Margin :percent%', ['percent' => (float) ($totals['margin'] ?? 0)])
                ->hint(__('Sales before VAT, minus product cost, order costs, reseller commission, other expenses and return loss.'));
            $metrics[] = ReportMetric::money('cogs', __('Product cost'), $totals['cogs'])
                ->icon('heroicon-o-cube')
                ->hint(__('The cost price of the sold products, as it was when each order was saved.'));
        }

        $metrics[] = ReportMetric::money('order_costs', __('Courier and order costs'), round($totals['order_cost'] + $totals['commission'], 2))
            ->icon('heroicon-o-truck')
            ->tone('warning')
            ->hint(__('Courier delivery and COD charges, other costs written on the orders, and reseller commission. Do not enter courier charges again as expenses.'));
        $metrics[] = ReportMetric::money('expenses', __('Other expenses'), $totals['expenses'])
            ->icon('heroicon-o-receipt-percent')
            ->tone('warning')
            ->url(ReportLinks::report('expenses', $filters))
            ->hint(__('Expenses dated in the period. Money paid for a supplier (shipping, ads) is left out: it is settled in that supplier account.'));
        $metrics[] = ReportMetric::money('loss', __('Return and cancel loss'), $totals['loss'])
            ->icon('heroicon-o-arrow-uturn-left')
            ->tone($totals['loss'] > 0 ? 'danger' : 'gray')
            ->sub(':returned returned · :cancelled cancelled', ['returned' => $totals['returned_orders'], 'cancelled' => $totals['cancelled_orders']])
            ->hint(User::currentCanSeeCostPrice()
                ? __('Costs of orders that were returned or cancelled, less return charges taken back from resellers, plus goods that came back damaged.')
                : __('Costs of orders that were returned or cancelled, less return charges taken back from resellers.'));
        $metrics[] = ReportMetric::number('delivered', __('Delivered orders'), $totals['delivered_orders'])
            ->icon('heroicon-o-check-circle')
            ->tone('success')
            ->sub(':amount', ['amount' => ['money', $totals['delivered_value']]])
            ->url(ReportLinks::report('sales', $filters, ['view' => 'delivered']));
        $metrics[] = ReportMetric::number('pending', __('Pending orders'), $totals['pending_orders'])
            ->icon('heroicon-o-clock')
            ->tone('warning')
            ->sub(':amount not delivered yet', ['amount' => ['money', $totals['pending_value']]])
            ->url(ReportLinks::report('sales', $filters, ['view' => 'pending']));

        if ($this->canSee(Purchase::class)) {
            $bought = PurchaseFigures::totals($this->purchaseFigures($filters)->listed());
            $metrics[] = ReportMetric::money('purchases', __('Purchases'), $bought['cost'])
                ->icon('heroicon-o-shopping-cart')
                ->tone('info')
                ->sub(':count purchases', ['count' => $bought['count']])
                ->url(ReportLinks::report('purchases', $filters));
        }

        $metrics[] = ReportMetric::money('money_in', __('Money in'), $in)
            ->icon('heroicon-o-arrow-down-tray')
            ->tone('success')
            ->url(ReportLinks::report('ledger', $filters))
            ->hint(__('Money received into any account in the period. Transfers between your own accounts are not counted.'));
        $metrics[] = ReportMetric::money('money_out', __('Money out'), $out)
            ->icon('heroicon-o-arrow-up-tray')
            ->tone('danger')
            ->url(ReportLinks::report('ledger', $filters))
            ->hint(__('Money paid out of any account in the period, transfer charges included. Transfers between your own accounts are not counted.'));

        return $metrics;
    }

    public function summaryTitle(): string
    {
        return __('Profit and loss');
    }

    public function summary(ReportFilters $filters): array
    {
        return User::currentCanSeeCostPrice() ? ProfitStatement::lines($this->salesFigures($filters)->totals()) : [];
    }

    public function charts(ReportFilters $filters): array
    {
        $figures = $this->salesFigures($filters);
        $trend = $figures->trend();
        $buckets = new PeriodBuckets($filters->from, $filters->to);

        $sales = ReportChart::line('trend', $trend['step'] === 'month' ? __('Sales by month') : __('Sales by day'))
            ->labels($buckets->labels())
            ->series(__('Sales'), array_column($trend['points'], 'sales'), ReportChart::COLOR_BLUE)
            ->overTime()
            ->wide();

        if (User::currentCanSeeCostPrice()) {
            $sales->series(__('Profit from sales'), array_column($trend['points'], 'profit'), ReportChart::COLOR_GREEN);
        }

        $moving = $this->money($filters);
        $totals = $figures->totals();

        return [
            SalesCharts::money($totals, User::currentCanSeeCostPrice()),
            SalesCharts::stages($totals),
            $sales,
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
        $figures = $this->salesFigures($filters);
        $totals = $figures->totals();

        $stages = collect(SalesFigures::bucketLabels())
            ->map(fn (string $label, string $bucket): array => [
                'name' => $label,
                'orders' => $totals['buckets'][$bucket]['count'],
                'value' => $totals['buckets'][$bucket]['value'],
            ])
            ->filter(fn (array $row): bool => $row['orders'] > 0)
            ->values();

        return [
            ReportBreakdown::make('now', __('Where the money is now'))
                ->columns([
                    ReportColumn::text('name', __('Where')),
                    ReportColumn::money('amount', __('Amount')),
                ])
                ->rows($this->standing($filters))
                ->hint(__('These are the balances as they are now, whatever period is chosen.')),
            ReportBreakdown::make('status', __('Where the orders are now'))
                ->columns([
                    ReportColumn::text('name', __('Stage')),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::money('value', __('Order value'))->sum(),
                ])
                ->rows($stages)
                ->bar('value'),
            ReportBreakdown::make('division', __('Division wise sales'))
                ->columns([
                    ReportColumn::text('name', __('Division')),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::money('sales', __('Sales'))->sum(),
                    ReportColumn::percent('share', __('Share')),
                ])
                ->rows($figures->byDivision())
                ->bar('sales'),
            ReportBreakdown::make('expenses', __('Expenses by category'))
                ->columns([
                    ReportColumn::text('name', __('Category')),
                    ReportColumn::number('count', __('Entries'))->sum(),
                    ReportColumn::money('amount', __('Amount'))->sum(),
                ])
                ->rows($figures->expensesByCategory())
                ->bar('amount'),
            ReportBreakdown::make('products', __('Top products'))
                ->columns([
                    ReportColumn::text('name', __('Product'))->wrap()->linkTo(
                        fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
                    ),
                    ReportColumn::number('quantity', __('Qty')),
                    ReportColumn::money('amount', __('Sales')),
                    ...(User::currentCanSeeCostPrice() ? [ReportColumn::money('profit', __('Profit'))->signed()] : []),
                ])
                ->rows($figures->topProducts())
                ->bar('amount')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        $monthly = (new PeriodBuckets($filters->from, $filters->to))->step === 'month';
        $canSeeCost = User::currentCanSeeCostPrice();

        $columns = [
            $monthly ? ReportColumn::month('period', __('Month')) : ReportColumn::date('period', __('Date')),
            ReportColumn::number('orders', __('Orders'))->sum(),
            ReportColumn::money('sales', __('Sales'))->sum(),
        ];

        // Product cost, courier, COD, other order costs and reseller commission together.
        if ($canSeeCost) {
            $columns[] = ReportColumn::money('cost', __('Product and order cost'))->sum();
        }

        $columns[] = ReportColumn::money('expenses', __('Other expenses'))->sum();
        $columns[] = ReportColumn::money('loss', __('Return and cancel loss'))->sum();

        if ($canSeeCost) {
            $columns[] = ReportColumn::money('profit', __('Profit'))->sum()->signed();
        }

        $columns[] = ReportColumn::money('money_in', __('Money in'))->sum();
        $columns[] = ReportColumn::money('money_out', __('Money out'))->sum();

        return $columns;
    }

    public function rows(ReportFilters $filters): iterable
    {
        $monthly = (new PeriodBuckets($filters->from, $filters->to))->step === 'month';
        $money = $this->money($filters)
            ->groupBy(fn (object $entry): string => substr((string) $entry->transaction_date, 0, 10).'|'.$entry->direction)
            ->map(fn (Collection $set): float => round((float) $set->sum('amount'), 2));

        $rows = [];

        foreach ($this->salesFigures($filters)->daily() as $date => $day) {
            $period = $monthly ? substr($date, 0, 7) : $date;
            $rows[$period] ??= ['period' => $period, 'orders' => 0, 'sales' => 0.0, 'cost' => 0.0, 'expenses' => 0.0, 'loss' => 0.0, 'profit' => 0.0, 'money_in' => 0.0, 'money_out' => 0.0];

            foreach (['orders', 'sales', 'cost', 'expenses', 'loss', 'profit'] as $key) {
                $rows[$period][$key] = round($rows[$period][$key] + $day[$key], 2);
            }

            $rows[$period]['orders'] = (int) $rows[$period]['orders'];
            $rows[$period]['money_in'] = round($rows[$period]['money_in'] + ($money[$date.'|in'] ?? 0.0), 2);
            $rows[$period]['money_out'] = round($rows[$period]['money_out'] + ($money[$date.'|out'] ?? 0.0), 2);
        }

        return array_values($rows);
    }

    public function screenSort(): ?array
    {
        return ['period', 'desc'];
    }

    /**
     * What is held and owed right now: the same figures as the account screens.
     *
     * @return array<int, array{name: string, amount: float}>
     */
    private function standing(ReportFilters $filters): array
    {
        $context = app(CompanyContext::class);
        $companyId = $context->isAllCompanies() ? null : $context->id();
        $balances = app(AccountBalanceService::class);

        $rows = [];

        if ($this->canSee(Account::class)) {
            $rows[] = ['name' => __('Cash, bank and mobile accounts'), 'amount' => round((float) Account::query()->manual()->where('is_active', true)->sum('current_balance'), 2)];
        }

        $rows[] = ['name' => __('Customers owe you'), 'amount' => round($balances->customerDue($companyId), 2)];

        if (User::currentCanSeeCostPrice()) {
            // The Stock report's own figure: with all companies shown, a shared stock pool is counted once.
            $rows[] = ['name' => __('Stock at cost price'), 'amount' => (new StockFigures)->totals()['cost_value']];
        }

        if ($this->canSee(Purchase::class)) {
            $rows[] = ['name' => __('Goods bought and still coming'), 'amount' => PurchaseFigures::totals($this->purchaseFigures($filters)->open())['cost']];
        }

        if ($this->canSee(Supplier::class)) {
            $rows[] = ['name' => __('You owe suppliers'), 'amount' => round((float) app(ReportService::class)->supplierDuesForExport()->sum('current_balance'), 2)];
        }

        return $rows;
    }

    private function canSee(string $model): bool
    {
        return auth()->user()?->can('viewAny', $model) ?? false;
    }

    private function salesFigures(ReportFilters $filters): SalesFigures
    {
        return $this->sales[$filters->key()] ??= new SalesFigures($filters->from, $filters->to);
    }

    private function purchaseFigures(ReportFilters $filters): PurchaseFigures
    {
        return $this->purchases[$filters->key()] ??= new PurchaseFigures($filters->from, $filters->to);
    }

    /** @return Collection<int, object> money that really came in or went out (transfers between own accounts left out) */
    private function money(ReportFilters $filters): Collection
    {
        return $this->ledger[$filters->key()] ??= TransactionLedger::query()
            ->whereDate('transaction_date', '>=', $filters->from->toDateString())
            ->whereDate('transaction_date', '<=', $filters->to->toDateString())
            ->where('type', '!=', 'fund_transfer')
            ->toBase()
            ->get(['direction', 'amount', 'transaction_date']);
    }
}
