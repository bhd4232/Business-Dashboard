<?php

namespace App\Reports\Definitions;

use App\Models\Order;
use App\Models\User;
use App\Reports\Figures\ProfitStatement;
use App\Reports\Figures\SalesCharts;
use App\Reports\Figures\SalesFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use Carbon\Carbon;

/**
 * The sales of a period with everything about them on one page: sales, cost, expenses, loss, net profit,
 * what is delivered / pending / returned, where it was sold, through which courier and channel, and the
 * orders themselves.
 */
class SalesReport extends ReportDefinition
{
    /** @var array<string, SalesFigures> */
    private array $figures = [];

    public function key(): string
    {
        return 'sales';
    }

    public function title(): string
    {
        return __('Sales Report');
    }

    public function description(): string
    {
        return __('Sales, cost, profit, returns and delivery for the chosen period.');
    }

    public function group(): string
    {
        return self::GROUP_SALES;
    }

    public function icon(): string
    {
        return 'heroicon-o-shopping-bag';
    }

    public function filename(): string
    {
        return 'sales-report';
    }

    public function emptyHeading(): string
    {
        return __('No sales found');
    }

    public function defaultViewLabel(): string
    {
        return __('Sales');
    }

    public function views(): array
    {
        return [
            'delivered' => __('Delivered'),
            'pending' => __('Pending'),
            'returned' => __('Returned'),
            'cancelled' => __('Cancelled'),
            'all' => __('All orders'),
        ];
    }

    public function metrics(ReportFilters $filters): array
    {
        $totals = $this->figures($filters)->totals();
        $canSeeCost = User::currentCanSeeCostPrice();
        $orderCosts = round($totals['order_cost'] + $totals['commission'], 2);

        $metrics = [
            ReportMetric::money('sales', __('Sales'), $totals['sales'])
                ->icon('heroicon-o-shopping-bag')
                ->tone('primary')
                ->sub(':count orders', ['count' => $totals['orders']])
                ->hint(__('What the confirmed, processing and completed orders of the period were billed.')),
        ];

        if ($canSeeCost) {
            $metrics[] = ReportMetric::money('cogs', __('Product cost'), $totals['cogs'])
                ->icon('heroicon-o-cube')
                ->hint(__('The cost price of the sold products, as it was when each order was saved.'));
        }

        $metrics[] = ReportMetric::money('order_costs', __('Courier and order costs'), $orderCosts)
            ->icon('heroicon-o-truck')
            ->tone('warning')
            ->sub('Courier :courier · COD :cod', ['courier' => ['money', $totals['courier_cost']], 'cod' => ['money', $totals['cod_charge']]])
            ->hint(__('Courier delivery and COD charges, other costs written on the orders, and reseller commission. Do not enter courier charges again as expenses.'));

        $metrics[] = ReportMetric::money('expenses', __('Other expenses'), $totals['expenses'])
            ->icon('heroicon-o-receipt-percent')
            ->tone('warning')
            ->hint(__('Expenses dated in the period. Money paid for a supplier (shipping, ads) is left out: it is settled in that supplier account.'));

        $metrics[] = ReportMetric::money('loss', __('Return and cancel loss'), $totals['loss'])
            ->icon('heroicon-o-arrow-uturn-left')
            ->tone($totals['loss'] > 0 ? 'danger' : 'gray')
            ->sub(':returned returned · :cancelled cancelled', ['returned' => $totals['returned_orders'], 'cancelled' => $totals['cancelled_orders']])
            ->hint($canSeeCost
                ? __('Costs of orders that were returned or cancelled, less return charges taken back from resellers, plus goods that came back damaged.')
                : __('Costs of orders that were returned or cancelled, less return charges taken back from resellers.'));

        if ($canSeeCost) {
            $metrics[] = ReportMetric::money('net_profit', $totals['net_profit'] >= 0 ? __('Net profit') : __('Net loss'), abs($totals['net_profit']))
                ->icon($totals['net_profit'] >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->tone($totals['net_profit'] >= 0 ? 'success' : 'danger')
                ->lead()
                ->sub('Margin :percent%', ['percent' => (float) ($totals['margin'] ?? 0)])
                ->hint(__('Sales before VAT, minus product cost, order costs, reseller commission, other expenses and return loss.'));
        }

        $metrics[] = ReportMetric::number('delivered', __('Delivered orders'), $totals['delivered_orders'])
            ->icon('heroicon-o-check-circle')
            ->tone('success')
            ->sub(':amount', ['amount' => ['money', $totals['delivered_value']]])
            ->url(ReportLinks::report('sales', $filters, ['view' => 'delivered']));

        $metrics[] = ReportMetric::number('pending', __('Pending orders'), $totals['pending_orders'])
            ->icon('heroicon-o-clock')
            ->tone('warning')
            ->sub(':amount not delivered yet', ['amount' => ['money', $totals['pending_value']]])
            ->hint(__('Orders waiting for confirmation, being prepared or with the courier.'))
            ->url(ReportLinks::report('sales', $filters, ['view' => 'pending']));

        $metrics[] = ReportMetric::number('returned', __('Returned orders'), $totals['returned_orders'])
            ->icon('heroicon-o-arrow-path')
            ->tone($totals['returned_orders'] > 0 ? 'danger' : 'gray')
            ->sub(':amount', ['amount' => ['money', $totals['returned_value']]])
            ->url(ReportLinks::report('sales', $filters, ['view' => 'returned']));

        $metrics[] = ReportMetric::money('collected', __('Collected'), $totals['paid'])
            ->icon('heroicon-o-banknotes')
            ->tone('info')
            ->sub(':amount still due', ['amount' => ['money', $totals['due']]]);

        return $metrics;
    }

    public function summaryTitle(): string
    {
        return __('Profit and loss');
    }

    public function summary(ReportFilters $filters): array
    {
        return User::currentCanSeeCostPrice() ? ProfitStatement::lines($this->figures($filters)->totals()) : [];
    }

    public function charts(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $trend = $figures->trend();
        $canSeeCost = User::currentCanSeeCostPrice();
        $labels = array_map(
            fn (string $key): string => $trend['step'] === 'month' ? Carbon::parse($key.'-01')->format('M Y') : Carbon::parse($key)->format('d M'),
            array_keys($trend['points']),
        );

        $line = ReportChart::line('trend', $trend['step'] === 'month' ? __('Sales by month') : __('Sales by day'))
            ->labels($labels)
            ->series(__('Sales'), array_column($trend['points'], 'sales'), ReportChart::COLOR_BLUE)
            ->overTime()
            ->wide();

        if ($canSeeCost) {
            $line->series(__('Profit from sales'), array_column($trend['points'], 'profit'), ReportChart::COLOR_GREEN);
        }

        $divisions = $figures->byDivision();

        $totals = $figures->totals();

        return [
            SalesCharts::money($totals, $canSeeCost),
            SalesCharts::stages($totals),
            $line,
            ReportChart::bar('divisions', __('Sales by division'))
                ->labels(array_column($divisions, 'name'))
                ->series(__('Sales'), array_column($divisions, 'sales'), ReportChart::COLOR_BLUE)
                ->horizontal(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $totals = $figures->totals();
        $canSeeCost = User::currentCanSeeCostPrice();
        $profit = fn (): array => $canSeeCost ? [ReportColumn::money('profit', __('Profit'))->signed()] : [];

        $status = collect(SalesFigures::bucketLabels())
            ->map(fn (string $label, string $bucket): array => [
                'name' => $label,
                'orders' => $totals['buckets'][$bucket]['count'],
                'value' => $totals['buckets'][$bucket]['value'],
            ])
            ->filter(fn (array $row): bool => $row['orders'] > 0)
            ->values();

        return [
            ReportBreakdown::make('status', __('Where the orders are now'))
                ->columns([
                    ReportColumn::text('name', __('Stage')),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::money('value', __('Order value'))->sum(),
                ])
                ->rows($status)
                ->bar('value'),

            ReportBreakdown::make('division', __('Division wise sales'))
                ->columns([
                    ReportColumn::text('name', __('Division')),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::money('sales', __('Sales'))->sum(),
                    ReportColumn::percent('share', __('Share')),
                    ReportColumn::number('delivered', __('Delivered'))->sum(),
                    ReportColumn::number('returned', __('Returned'))->sum(),
                    ...$profit(),
                ])
                ->rows($figures->byDivision())
                ->hint(__('The division is read from the delivery address of each order. An address that names no district or known area is listed separately.'))
                ->bar('sales')
                ->wide(),

            ReportBreakdown::make('district', __('Top districts'))
                ->columns([
                    ReportColumn::text('name', __('District')),
                    ReportColumn::text('division', __('Division')),
                    ReportColumn::number('orders', __('Orders')),
                    ReportColumn::money('sales', __('Sales')),
                    ...$profit(),
                ])
                ->rows($figures->byDistrict())
                ->bar('sales'),

            ReportBreakdown::make('source', __('Sales by channel'))
                ->columns([
                    ReportColumn::text('name', __('Channel')),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::money('sales', __('Sales'))->sum(),
                    ...$profit(),
                ])
                ->rows($figures->bySource())
                ->bar('sales'),

            ReportBreakdown::make('courier', __('Courier delivery'))
                ->columns([
                    ReportColumn::text('name', __('Courier')),
                    ReportColumn::number('parcels', __('Orders'))->sum(),
                    ReportColumn::number('delivered', __('Delivered'))->sum(),
                    ReportColumn::number('returned', __('Returned'))->sum(),
                    ReportColumn::percent('success', __('Success rate')),
                    ReportColumn::money('cost', __('Charges'))->sum(),
                ])
                ->rows($figures->byCourier())
                ->hint(__('Success rate: delivered out of delivered and returned orders.'))
                ->wide(),

            ReportBreakdown::make('payment', __('Money by payment method'))
                ->columns([
                    ReportColumn::text('name', __('Method')),
                    ReportColumn::number('count', __('Payments')),
                    ReportColumn::money('amount', __('Amount'))->sum(),
                ])
                ->rows($figures->byPayment())
                ->bar('amount'),

            ReportBreakdown::make('products', __('Top products'))
                ->columns([
                    ReportColumn::text('name', __('Product'))->wrap()->linkTo(
                        fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
                    ),
                    ReportColumn::number('quantity', __('Qty')),
                    ReportColumn::money('amount', __('Sales')),
                    ...$profit(),
                ])
                ->rows($figures->topProducts())
                ->bar('amount')
                ->wide(),

            ReportBreakdown::make('customers', __('Top customers'))
                ->columns([
                    ReportColumn::text('name', __('Customer')),
                    ReportColumn::text('phone', __('Phone'))->copyable(),
                    ReportColumn::number('orders', __('Orders')),
                    ReportColumn::money('amount', __('Sales')),
                    ReportColumn::money('due', __('Due')),
                    ...$profit(),
                ])
                ->rows($figures->topCustomers())
                ->bar('amount')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        // The money comes first, so cost, profit and due are seen without scrolling sideways.
        $columns = [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('invoice', __('Invoice'))->copyable(),
            ReportColumn::text('customer', __('Customer')),
            ReportColumn::money('total', __('Total'))->sum(),
        ];

        if (User::currentCanSeeCostPrice()) {
            $columns[] = ReportColumn::money('cost', __('Cost'))->sum();
            $columns[] = ReportColumn::money('profit', __('Profit'))->sum()->signed();
        }

        return [
            ...$columns,
            ReportColumn::money('due', __('Due'))->sum(),
            ReportColumn::badge('status', __('Status')),
            ReportColumn::text('region', __('District')),
            ReportColumn::money('delivery_charge', __('Delivery charge'))->sum(),
            ReportColumn::money('courier_cost', __('Courier charge'))->sum(),
            ReportColumn::money('cod_charge', __('COD charge'))->sum(),
            ReportColumn::money('net', __('Net after courier'))->sum(),
            ReportColumn::money('paid', __('Paid'))->sum(),
            ReportColumn::text('delivery', __('Delivery')),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return collect($this->figures($filters)->orders())
            ->filter(fn (array $order): bool => match ($filters->view) {
                'delivered', 'returned', 'cancelled' => $order['bucket'] === $filters->view,
                'pending' => SalesFigures::isPending($order['bucket']),
                'all' => true,
                default => $order['accounted'],
            })
            ->map(function (array $order): array {
                // Drafts, cancelled and returned orders are not sales: they owe nothing and earn nothing.
                $sold = $order['accounted'];

                return [
                    'date' => $order['date'],
                    'invoice' => $order['number'],
                    'customer' => $order['customer'],
                    'region' => $order['district'] === null ? null : __($order['district']),
                    'total' => $order['total'],
                    // What the customer paid for delivery, and what the courier took for it (owner report 2026-12-17).
                    'delivery_charge' => $order['delivery_charge'],
                    'courier_cost' => $order['courier_cost'],
                    'cod_charge' => $order['cod_charge'],
                    'net' => $sold ? round($order['total'] - $order['courier_cost'] - $order['cod_charge'], 2) : null,
                    'paid' => $order['paid'],
                    'due' => $sold ? $order['due'] : null,
                    'cost' => $sold ? $order['cost'] : null,
                    'profit' => $sold ? $order['profit'] : null,
                    'delivery' => $order['delivery_status'] ? __(Order::DELIVERY_STATUSES[$order['delivery_status']] ?? (string) str($order['delivery_status'])->headline()) : null,
                    'status' => $order['status'],
                ];
            })
            ->values();
    }

    public function screenSort(): ?array
    {
        return ['date', 'desc'];
    }

    private function figures(ReportFilters $filters): SalesFigures
    {
        return $this->figures[$filters->from->toDateString().'|'.$filters->to->toDateString()] ??= new SalesFigures($filters->from, $filters->to);
    }
}
