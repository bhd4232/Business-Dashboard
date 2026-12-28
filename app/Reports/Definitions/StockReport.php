<?php

namespace App\Reports\Definitions;

use App\Models\User;
use App\Reports\Figures\StockFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;

class StockReport extends ReportDefinition
{
    /** @var array<string, StockFigures> */
    private array $figures = [];

    public function key(): string
    {
        return 'stock';
    }

    public function title(): string
    {
        return __('Stock Report');
    }

    public function description(): string
    {
        return __('Current product stock, reorder level, and pricing.');
    }

    public function group(): string
    {
        return self::GROUP_INVENTORY;
    }

    public function icon(): string
    {
        return 'heroicon-o-cube';
    }

    public function filename(): string
    {
        return 'stock-report';
    }

    public function emptyHeading(): string
    {
        return __('No products found');
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function metrics(ReportFilters $filters): array
    {
        $totals = $this->figures($filters)->totals();
        $canSeeCost = User::currentCanSeeCostPrice();
        $lowStockReport = ReportLinks::report('low-stock', $filters);
        $metrics = [];

        if ($canSeeCost) {
            $metrics[] = ReportMetric::money('stock_value', __('Stock value at cost'), $totals['cost_value'])
                ->icon('heroicon-o-banknotes')
                ->tone('primary')
                ->lead()
                ->hint(__('Pieces in stock × cost price; a product with variations uses every active variation at its own cost price, or the product\'s. It is the same figure as the Inventory Value account. When all companies are shown, stock shared by a stock pool is counted once.'));
        }

        $sale = ReportMetric::money('sale_value', __('Value at selling price'), $totals['sale_value'])
            ->icon('heroicon-o-tag')
            ->tone('info')
            ->hint(__('What the pieces in stock would bring at today\'s selling price.'));

        $metrics[] = $canSeeCost ? $sale : $sale->lead();

        if ($canSeeCost) {
            $profit = round($totals['sale_value'] - $totals['cost_value'], 2);

            $metrics[] = ReportMetric::money('potential_profit', __('Possible profit'), $profit)
                ->icon('heroicon-o-arrow-trending-up')
                ->tone($profit >= 0 ? 'success' : 'danger')
                ->hint(__('Value at selling price minus stock value at cost. Discounts, courier charges and returns are not taken off it.'));
        }

        $metrics[] = ReportMetric::number('products', __('Products'), $totals['products'])
            ->icon('heroicon-o-rectangle-stack');
        $metrics[] = ReportMetric::number('pieces', __('Pieces in stock'), $totals['pieces'])
            ->icon('heroicon-o-cube');
        $metrics[] = ReportMetric::number('out_of_stock', __('Out of stock'), $totals['out_of_stock'])
            ->icon('heroicon-o-x-circle')
            ->tone($totals['out_of_stock'] > 0 ? 'danger' : 'gray')
            ->url($lowStockReport);
        $metrics[] = ReportMetric::number('low_stock', __('Low stock'), $totals['low_stock'])
            ->icon('heroicon-o-exclamation-triangle')
            ->tone($totals['low_stock'] > 0 ? 'warning' : 'gray')
            ->hint(__('Products at or below their reorder level, those out of stock included.'))
            ->url($lowStockReport);

        return $metrics;
    }

    public function charts(ReportFilters $filters): array
    {
        $canSeeCost = User::currentCanSeeCostPrice();
        $value = $canSeeCost ? 'cost_value' : 'sale_value';
        $categories = collect($this->figures($filters)->byCategory($canSeeCost));
        $shown = $categories->take(7);

        if ($categories->count() > 7) {
            $shown->push(['name' => __('Other categories'), $value => round((float) $categories->skip(7)->sum($value), 2)]);
        }

        return [
            ReportChart::bar('categories', $canSeeCost ? __('Stock value by category') : __('Value at selling price by category'))
                ->labels($shown->pluck('name')->all())
                ->series($canSeeCost ? __('Stock value at cost') : __('Value at selling price'), $shown->pluck($value)->all(), ReportChart::COLOR_BLUE)
                ->horizontal(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $canSeeCost = User::currentCanSeeCostPrice();
        $value = $canSeeCost ? 'cost_value' : 'sale_value';

        $top = $figures->products()
            ->filter(fn (array $product): bool => $product[$value] > 0)
            ->sortByDesc($value)
            ->take(10)
            ->values()
            ->map(fn (array $product): array => [
                'product_id' => $product['id'],
                'name' => $product['name'],
                'pieces' => $product['pieces'],
                'cost_value' => $canSeeCost ? $product['cost_value'] : null,
                'sale_value' => $product['sale_value'],
            ]);

        $valueColumns = fn (bool $summed): array => collect([
            ...($canSeeCost ? [ReportColumn::money('cost_value', __('Stock value at cost'))] : []),
            ReportColumn::money('sale_value', __('Value at selling price')),
        ])->map(fn (ReportColumn $column): ReportColumn => $summed ? $column->sum() : $column)->all();

        return [
            ReportBreakdown::make('category', __('Stock by category'))
                ->columns([
                    ReportColumn::text('name', __('Category')),
                    ReportColumn::number('products', __('Products'))->sum(),
                    ReportColumn::number('pieces', __('Pieces'))->sum(),
                    ...$valueColumns(true),
                    ...($canSeeCost ? [ReportColumn::money('profit', __('Possible profit'))->sum()->signed()] : []),
                ])
                ->rows(collect($figures->byCategory($canSeeCost))
                    ->map(fn (array $row): array => $canSeeCost ? $row : [...$row, 'cost_value' => null, 'profit' => null]))
                ->bar($value)
                ->wide(),

            ReportBreakdown::make('top', __('Most money in stock'))
                ->columns([
                    ReportColumn::text('name', __('Product'))->wrap()->linkTo(
                        fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
                    ),
                    ReportColumn::number('pieces', __('Pieces')),
                    ...$valueColumns(false),
                ])
                ->rows($top)
                ->bar($value)
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        $canSeeCost = User::currentCanSeeCostPrice();

        return [
            ReportColumn::text('sku', __('SKU'))->copyable(),
            ReportColumn::text('product', __('Product'))->wrap()->linkTo(
                fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
            ),
            ReportColumn::text('category', __('Category')),
            ReportColumn::number('stock', __('Stock'))->sum(),
            ReportColumn::number('reorder', __('Reorder Level')),
            ...($canSeeCost ? [ReportColumn::money('cost', __('Cost Price'))] : []),
            ReportColumn::money('sale_price', __('Sale Price')),
            ...($canSeeCost ? [ReportColumn::money('stock_value', __('Stock value at cost'))->sum()] : []),
            ReportColumn::money('sale_value', __('Value at selling price'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return $this->figures($filters)->products()
            ->map(fn (array $product): array => $this->productRow($product));
    }

    public function screenSort(): ?array
    {
        return ['product', 'asc'];
    }

    /**
     * @param  array<string, mixed>  $product  a line of StockFigures::products()
     * @return array<string, mixed>
     */
    protected function productRow(array $product): array
    {
        $canSeeCost = User::currentCanSeeCostPrice();

        return [
            'product_id' => $product['id'],
            'sku' => $product['sku'],
            'product' => $product['name'],
            'category' => $product['category'],
            'stock' => $product['pieces'],
            'reorder' => $product['reorder'],
            'cost' => $canSeeCost ? $product['cost'] : null,
            'sale_price' => $product['price'],
            'stock_value' => $canSeeCost ? $product['cost_value'] : null,
            'sale_value' => $product['sale_value'],
        ];
    }

    protected function figures(ReportFilters $filters): StockFigures
    {
        return $this->figures[$filters->key()] ??= new StockFigures;
    }
}
