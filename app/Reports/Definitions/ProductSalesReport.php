<?php

namespace App\Reports\Definitions;

use App\Models\User;
use App\Reports\Figures\ProductFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use Illuminate\Support\Collection;

/**
 * Every product sold in a period, one row each, best first. The figures of a product are the same ones its own
 * Product report shows (see ProductFigures).
 */
class ProductSalesReport extends ReportDefinition
{
    /** @var array<string, ProductFigures> */
    private array $figures = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $products = [];

    public function key(): string
    {
        return 'product-sales';
    }

    public function title(): string
    {
        return __('Sales by product');
    }

    public function description(): string
    {
        return __('Every product sold in the period: how many, for how much and what is left in stock.');
    }

    public function group(): string
    {
        return self::GROUP_SALES;
    }

    public function icon(): string
    {
        return 'heroicon-o-squares-2x2';
    }

    public function filename(): string
    {
        return 'sales-by-product';
    }

    public function emptyHeading(): string
    {
        return __('No products sold in this period');
    }

    public function metrics(ReportFilters $filters): array
    {
        $rows = collect($this->products($filters));
        $sum = ProductFigures::sum($this->figures($filters)->lines());
        $best = $rows->first(fn (array $row): bool => $row['units'] > 0);

        $metrics = [
            ReportMetric::money('sales', __('Sales'), $sum['amount'])
                ->icon('heroicon-o-shopping-bag')
                ->tone('primary')
                ->lead()
                ->hint(__('Price times quantity of the products on confirmed, processing and completed orders. Delivery charge and discount belong to the whole order and are not counted here.')),
            ReportMetric::number('products', __('Products sold'), $rows->where('units', '>', 0)->count())
                ->icon('heroicon-o-cube')
                ->tone('primary'),
            ReportMetric::number('units', __('Units sold'), $sum['units'])
                ->icon('heroicon-o-squares-plus'),
        ];

        if ($best !== null) {
            $metrics[] = ReportMetric::money('best_seller', __('Best seller'), $best['sales'])
                ->icon('heroicon-o-trophy')
                ->tone('success')
                ->sub(':name', ['name' => $best['name']])
                ->url(ReportLinks::product($best['product_id'], $filters));
        }

        if (! User::currentCanSeeCostPrice()) {
            return $metrics;
        }

        $profit = $sum['profit'];

        $metrics[] = ReportMetric::money('cost', __('Product cost'), $sum['cost'])
            ->icon('heroicon-o-calculator')
            ->tone('warning')
            ->hint(__('The cost price of the sold pieces, as it was when each order was saved.'));
        $metrics[] = ReportMetric::money('profit', $profit >= 0 ? __('Profit') : __('Loss'), abs($profit))
            ->icon($profit >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
            ->tone($profit >= 0 ? 'success' : 'danger')
            ->hint(__('Sales of the product minus its cost. Delivery charge, discount, courier charges and reseller commission belong to a whole order and are not taken off here.'));
        $metrics[] = ReportMetric::percent('margin', __('Margin'), $sum['amount'] > 0 ? $profit / $sum['amount'] * 100 : null)
            ->icon('heroicon-o-chart-pie');

        return $metrics;
    }

    public function charts(ReportFilters $filters): array
    {
        $top = collect($this->products($filters))->where('sales', '>', 0)->take(10);

        return [
            ReportChart::bar('top_products', __('Top 10 products by sales'))
                ->labels($top->pluck('name')->all())
                ->series(__('Sales'), $top->pluck('sales')->all(), ReportChart::COLOR_BLUE)
                ->horizontal()
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $canSeeCost = User::currentCanSeeCostPrice();

        $categories = collect($this->products($filters))
            ->groupBy('category')
            ->map(fn (Collection $set, string $name): array => [
                'name' => $name,
                'products' => $set->where('units', '>', 0)->count(),
                'units' => (int) $set->sum('units'),
                'sales' => round((float) $set->sum('sales'), 2),
                'cost' => round((float) $set->sum('cost'), 2),
                'profit' => round((float) $set->sum('profit'), 2),
            ])
            ->sortByDesc('sales')
            ->values();

        return [
            ReportBreakdown::make('category', __('Sales by category'))
                ->columns([
                    ReportColumn::text('name', __('Category')),
                    ReportColumn::number('products', __('Products'))->sum(),
                    ReportColumn::number('units', __('Units'))->sum(),
                    ReportColumn::money('sales', __('Sales'))->sum(),
                    ...($canSeeCost ? [
                        ReportColumn::money('cost', __('Product cost'))->sum(),
                        ReportColumn::money('profit', __('Profit'))->sum()->signed(),
                    ] : []),
                ])
                ->rows($categories)
                ->bar('sales')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        $columns = [
            ReportColumn::text('name', __('Product'))->wrap()->linkTo(
                fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
            ),
            ReportColumn::text('sku', __('SKU'))->copyable(),
            ReportColumn::text('category', __('Category')),
            ReportColumn::number('units', __('Units sold'))->sum(),
            ReportColumn::number('returned', __('Returned units'))->sum(),
            ReportColumn::money('sales', __('Sales'))->sum(),
        ];

        if (User::currentCanSeeCostPrice()) {
            $columns[] = ReportColumn::money('cost', __('Product cost'))->sum();
            $columns[] = ReportColumn::money('profit', __('Profit'))->sum()->signed();
            $columns[] = ReportColumn::percent('margin', __('Margin'));
        }

        $columns[] = ReportColumn::number('stock', __('Current stock'));

        return $columns;
    }

    public function rows(ReportFilters $filters): iterable
    {
        $rows = collect($this->products($filters));

        return User::currentCanSeeCostPrice()
            ? $rows
            : $rows->map(fn (array $row): array => [...$row, 'cost' => null, 'profit' => null, 'margin' => null]);
    }

    public function screenSort(): ?array
    {
        return ['sales', 'desc'];
    }

    /**
     * One row per product that was sold or came back, biggest sales first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function products(ReportFilters $filters): array
    {
        return $this->products[$this->period($filters)] ??= $this->build($filters);
    }

    /** @return array<int, array<string, mixed>> */
    private function build(ReportFilters $filters): array
    {
        $groups = collect($this->figures($filters)->lines())->groupBy('product_id');
        $products = ProductFigures::products($groups->keys()->all());

        return $groups
            ->map(function (Collection $set, int $id) use ($products): array {
                $product = $products->get($id);
                $sum = ProductFigures::sum($set);
                $name = $product?->name ?? __('Deleted product');

                return [
                    // No link for a product that is gone for good.
                    'product_id' => $product === null ? null : $id,
                    'name' => $product?->trashed() ? $name.' ('.__('In Trash').')' : $name,
                    'sku' => $product?->sku,
                    'category' => $product?->category?->name ?? __('No category'),
                    'units' => $sum['units'],
                    'returned' => $sum['returned'],
                    'sales' => $sum['amount'],
                    'cost' => $sum['cost'],
                    'profit' => $sum['profit'],
                    'margin' => $sum['amount'] > 0 ? round($sum['profit'] / $sum['amount'] * 100, 1) : null,
                    'stock' => $product === null ? null : (int) $product->stock,
                ];
            })
            ->filter(fn (array $row): bool => $row['units'] > 0 || $row['returned'] > 0)
            ->sortByDesc('sales')
            ->values()
            ->all();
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
