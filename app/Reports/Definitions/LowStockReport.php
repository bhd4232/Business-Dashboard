<?php

namespace App\Reports\Definitions;

use App\Models\User;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use Illuminate\Support\Collection;

class LowStockReport extends StockReport
{
    public function key(): string
    {
        return 'low-stock';
    }

    public function title(): string
    {
        return __('Low Stock Report');
    }

    public function description(): string
    {
        return __('Products that are at or below reorder level.');
    }

    public function icon(): string
    {
        return 'heroicon-o-exclamation-triangle';
    }

    public function filename(): string
    {
        return 'low-stock-report';
    }

    public function metrics(ReportFilters $filters): array
    {
        $low = $this->low($filters);
        $selling = $low->where('sold', '>', 0);

        return [
            ReportMetric::number('low_stock', __('Low stock products'), $low->count())
                ->icon('heroicon-o-exclamation-triangle')
                ->tone($low->isEmpty() ? 'gray' : 'warning')
                ->lead()
                ->hint(__('Products at or below their reorder level, those out of stock included.')),
            ReportMetric::number('out_of_stock', __('Out of stock'), $low->filter(fn (array $product): bool => $product['pieces'] <= 0)->count())
                ->icon('heroicon-o-x-circle')
                ->tone($low->contains(fn (array $product): bool => $product['pieces'] <= 0) ? 'danger' : 'gray')
                ->hint(__('Products with no pieces left.')),
            ReportMetric::number('short', __('Pieces below reorder level'), (int) $low->sum('short'))
                ->icon('heroicon-o-arrow-down-circle')
                ->tone($low->sum('short') > 0 ? 'warning' : 'gray')
                ->hint(__('How many pieces are needed to bring every listed product back up to its reorder level.')),
            ReportMetric::number('sold_30', __('Sold in the last 30 days'), (int) $low->sum('sold'))
                ->icon('heroicon-o-arrow-trending-up')
                ->tone('info')
                ->sub(':count products still selling', ['count' => $selling->count()])
                ->hint(__('Pieces of the listed products sold on confirmed, processing and completed orders dated in the last 30 days, less returned pieces.')),
        ];
    }

    public function charts(ReportFilters $filters): array
    {
        $top = $this->low($filters)->where('sold', '>', 0)->sortByDesc('sold')->take(8)->values();

        return [
            ReportChart::bar('selling', __('Low stock products that sell the most'))
                ->labels($top->pluck('name')->all())
                ->series(__('Sold in the last 30 days'), $top->pluck('sold')->all(), ReportChart::COLOR_BLUE)
                ->horizontal()
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $rows = $this->low($filters)
            ->groupBy(fn (array $product): string => (string) ($product['category'] ?? __('No category')))
            ->map(fn (Collection $set, string|int $name): array => [
                'name' => (string) $name,
                'products' => $set->count(),
                'out_of_stock' => $set->filter(fn (array $product): bool => $product['pieces'] <= 0)->count(),
                'short' => (int) $set->sum('short'),
                'sold' => (int) $set->sum('sold'),
            ])
            ->sortByDesc('products')
            ->values();

        return [
            ReportBreakdown::make('category', __('Low stock by category'))
                ->columns([
                    ReportColumn::text('name', __('Category')),
                    ReportColumn::number('products', __('Products'))->sum(),
                    ReportColumn::number('out_of_stock', __('Out of stock'))->sum(),
                    ReportColumn::number('short', __('Pieces below reorder level'))->sum(),
                    ReportColumn::number('sold', __('Sold in the last 30 days'))->sum(),
                ])
                ->rows($rows)
                ->bar('products')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::text('sku', __('SKU'))->copyable(),
            ReportColumn::text('product', __('Product'))->wrap()->linkTo(
                fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
            ),
            ReportColumn::text('category', __('Category')),
            ReportColumn::badge('stock', __('Stock'), 'warning'),
            ReportColumn::number('reorder', __('Reorder Level')),
            ReportColumn::number('short', __('Pieces below reorder level'))->sum(),
            ReportColumn::number('sold_30', __('Sold in the last 30 days'))->sum(),
            ...(User::currentCanSeeCostPrice() ? [ReportColumn::money('cost', __('Cost Price'))] : []),
            ReportColumn::money('sale_price', __('Sale Price')),
        ];
    }

    /**
     * The products that need buying first come first: what sells most, then what is nearly gone.
     */
    public function rows(ReportFilters $filters): iterable
    {
        return $this->low($filters)
            ->sortBy([['sold', 'desc'], ['pieces', 'asc'], ['name', 'asc']])
            ->values()
            ->map(fn (array $product): array => [
                ...$this->productRow($product),
                'short' => $product['short'],
                'sold_30' => $product['sold'],
            ]);
    }

    public function screenSort(): ?array
    {
        return null;
    }

    /**
     * @return Collection<int, array<string, mixed>> the low stock products, each with `short` and `sold`
     */
    private function low(ReportFilters $filters): Collection
    {
        $figures = $this->figures($filters);

        return $figures->lowStock()
            ->map(fn (array $product): array => [...$product, 'sold' => $figures->soldInLast30Days($product)]);
    }
}
