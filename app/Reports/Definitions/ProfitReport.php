<?php

namespace App\Reports\Definitions;

use App\Models\User;
use App\Reports\Figures\ProductFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use App\Services\ReportService;
use Illuminate\Support\Collection;

class ProfitReport extends ReportDefinition
{
    /** @var array<string, ProductFigures> */
    private array $figures = [];

    /** @var array<string, array{revenue: float, cost: float}> */
    private array $totals = [];

    public function key(): string
    {
        return 'profit';
    }

    public function title(): string
    {
        return __('Product Profit Report');
    }

    public function description(): string
    {
        return __('Product-wise revenue, cost, and profit from sales.');
    }

    public function group(): string
    {
        return self::GROUP_SALES;
    }

    public function icon(): string
    {
        return 'heroicon-o-chart-pie';
    }

    public function filename(): string
    {
        return 'product-profit-report';
    }

    public function emptyHeading(): string
    {
        return __('No profit data found');
    }

    /** Every figure of it is a cost figure. */
    public function canAccess(): bool
    {
        return User::currentCanSeeCostPrice();
    }

    public function metrics(ReportFilters $filters): array
    {
        ['revenue' => $revenue, 'cost' => $cost] = $this->totals($filters);
        $profit = round($revenue - $cost, 2);

        return [
            ReportMetric::money('revenue', __('Revenue'), $revenue)
                ->icon('heroicon-o-shopping-bag')
                ->tone('primary')
                ->hint(__('Product sales, delivery and packaging charges, less the discounts, on confirmed, processing and completed orders.')),
            ReportMetric::money('cost', __('Cost'), $cost)
                ->icon('heroicon-o-calculator')
                ->tone('warning')
                ->hint(__('Product cost when sold, courier and other order costs, and reseller commission.')),
            ReportMetric::money('profit', $profit >= 0 ? __('Profit') : __('Loss'), abs($profit))
                ->icon($profit >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->tone($profit >= 0 ? 'success' : 'danger')
                ->lead()
                ->hint(__('Revenue minus cost. Business expenses and return losses are not part of this report; the Sales report has them.')),
            ReportMetric::percent('margin', __('Margin'), $revenue > 0 ? $profit / $revenue * 100 : null)
                ->icon('heroicon-o-chart-pie'),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $lines = collect($this->figures($filters)->lines())->filter(fn (array $line): bool => $line['order']['accounted']);
        $names = ProductFigures::products($lines->pluck('product_id')->unique()->all())->map->name;
        $name = fn (int $id): string => $names[$id] ?? __('Deleted product');
        $link = fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters);

        $products = $lines
            ->groupBy('product_id')
            ->map(function (Collection $set, int $id) use ($name): array {
                $sum = ProductFigures::sum($set);

                return [
                    'product_id' => $id,
                    'name' => $name($id),
                    'units' => $sum['units'],
                    'revenue' => $sum['amount'],
                    'cost' => $sum['cost'],
                    'profit' => $sum['profit'],
                ];
            })
            ->filter(fn (array $row): bool => $row['profit'] > 0)
            ->sortByDesc('profit')
            ->take(10)
            ->values();

        $atALoss = $lines
            ->filter(fn (array $line): bool => $line['amount'] < $line['cost'])
            ->map(fn (array $line): array => [
                'product_id' => $line['product_id'],
                'date' => $line['order']['date'],
                'invoice' => $line['order']['number'],
                'product' => $name($line['product_id']),
                'quantity' => $line['quantity'],
                'revenue' => $line['amount'],
                'cost' => $line['cost'],
                'profit' => round($line['amount'] - $line['cost'], 2),
            ])
            ->sortBy('profit')
            ->values();

        return [
            ReportBreakdown::make('profitable', __('Most profitable products'))
                ->columns([
                    ReportColumn::text('name', __('Product'))->wrap()->linkTo($link),
                    ReportColumn::number('units', __('Units')),
                    ReportColumn::money('revenue', __('Sales')),
                    ReportColumn::money('cost', __('Product cost')),
                    ReportColumn::money('profit', __('Profit'))->signed(),
                ])
                ->rows($products)
                ->hint(__('Sales of the product minus its cost. Delivery charge, discount, courier charges and reseller commission belong to a whole order and are not taken off here.'))
                ->bar('profit')
                ->wide(),

            ReportBreakdown::make('losses', __('Lines sold at a loss'))
                ->columns([
                    ReportColumn::date('date', __('Date')),
                    ReportColumn::text('invoice', __('Invoice'))->copyable(),
                    ReportColumn::text('product', __('Product'))->wrap()->linkTo($link),
                    ReportColumn::number('quantity', __('Qty'))->sum(),
                    ReportColumn::money('revenue', __('Sales'))->sum(),
                    ReportColumn::money('cost', __('Product cost'))->sum(),
                    ReportColumn::money('profit', __('Profit'))->sum()->signed(),
                ])
                ->rows($atALoss)
                ->hint(__('Order lines sold for less than the product cost.'))
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('invoice', __('Invoice'))->copyable(),
            ReportColumn::text('product', __('Product'))->wrap(),
            ReportColumn::number('quantity', __('Qty'))->sum(),
            ReportColumn::money('revenue', __('Revenue'))->sum(),
            ReportColumn::money('cost', __('Cost'))->sum(),
            ReportColumn::money('profit', __('Profit'))->sum()->signed(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return app(ReportService::class)->profitForExport($filters->from, $filters->to);
    }

    /** The sums of the rows below, so the cards and the table footer are one number. */
    private function totals(ReportFilters $filters): array
    {
        return $this->totals[$this->period($filters)] ??= collect($this->rows($filters))->reduce(
            fn (array $carry, array $row): array => [
                'revenue' => round($carry['revenue'] + $row['revenue'], 2),
                'cost' => round($carry['cost'] + $row['cost'], 2),
            ],
            ['revenue' => 0.0, 'cost' => 0.0],
        );
    }

    private function figures(ReportFilters $filters): ProductFigures
    {
        return $this->figures[$this->period($filters)] ??= new ProductFigures($filters->from, $filters->to);
    }

    private function period(ReportFilters $filters): string
    {
        return $filters->from->toDateString().'|'.$filters->to->toDateString();
    }
}
