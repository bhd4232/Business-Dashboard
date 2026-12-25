<?php

namespace App\Reports\Figures;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockPool;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Support\Collection;

/**
 * Every stock number of the Stock and Low stock reports, worked out once from the products and their active
 * variations, so the cards, the chart, the tables and the rows can never disagree.
 *
 * The money rules are those of AccountBalanceService::inventoryValue() (the Inventory Value account): a simple
 * product is pieces x its cost price, a product with variations is every active variation's pieces x its own cost
 * price (or the product's). When more than one company is shown at once, the stock of a stock pool is one physical
 * stock, so it is listed and counted once, here and in the account.
 */
final class StockFigures
{
    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $products = null;

    /** @var Collection<int, float>|null product id => pieces sold in the last 30 days */
    private ?Collection $sold = null;

    private readonly bool $oncePerPool;

    public function __construct()
    {
        $this->oncePerPool = ! app(CompanyContext::class)->hasCompany();
    }

    /**
     * The products in the order they were added. `ids` holds the product's own id, or every member of a shared
     * stock pool when the pool is counted once.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function products(): Collection
    {
        if ($this->products !== null) {
            return $this->products;
        }

        $rows = Product::query()
            ->toBase()
            ->orderBy('id')
            ->get(['id', 'sku', 'name', 'category_id', 'stock', 'reorder_level', 'has_variants', 'cost_price', 'sale_price', 'price', 'stock_pool_id']);

        $variants = ProductVariant::query()
            ->where('is_active', true)
            ->whereIn('product_id', Product::query()->where('has_variants', true)->select('products.id'))
            ->toBase()
            ->get(['product_id', 'stock', 'cost_price', 'sale_price'])
            ->groupBy('product_id');

        $categories = Category::query()
            ->whereIn('id', $rows->pluck('category_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        $products = $rows->map(function (object $row) use ($variants, $categories): array {
            $pieces = (int) $row->stock;
            $cost = (float) $row->cost_price;
            $price = (float) ($row->sale_price ?? $row->price ?? 0);
            $costValue = $pieces * $cost;
            $saleValue = $pieces * $price;

            if ($row->has_variants) {
                $set = $variants->get($row->id, collect());
                $costValue = $set->sum(fn (object $variant): float => (int) $variant->stock * (float) ($variant->cost_price ?? $cost));
                $saleValue = $set->sum(fn (object $variant): float => (int) $variant->stock * (float) ($variant->sale_price ?? $price));

                // The list shows one price for all the variations: what a piece costs or sells for on average.
                if ($pieces > 0) {
                    $cost = round($costValue / $pieces, 2);
                    $price = round($saleValue / $pieces, 2);
                }
            }

            return [
                'id' => (int) $row->id,
                'ids' => [(int) $row->id],
                'pool_id' => $row->has_variants || $row->stock_pool_id === null ? null : (int) $row->stock_pool_id,
                'sku' => $row->sku,
                'name' => $row->name,
                'category' => $row->category_id === null ? null : ($categories[$row->category_id] ?? null),
                'pieces' => $pieces,
                'reorder' => (int) $row->reorder_level,
                'cost' => $cost,
                'price' => $price,
                'cost_value' => round($costValue, 2),
                'sale_value' => round($saleValue, 2),
            ];
        })->values();

        return $this->products = $this->oncePerPool ? $this->mergePools($products) : $products;
    }

    /** @return array{products: int, pieces: int, cost_value: float, sale_value: float, out_of_stock: int, low_stock: int} */
    public function totals(): array
    {
        $products = $this->products();

        return [
            'products' => $products->count(),
            'pieces' => (int) $products->sum('pieces'),
            'cost_value' => round((float) $products->sum('cost_value'), 2),
            'sale_value' => round((float) $products->sum('sale_value'), 2),
            'out_of_stock' => $products->filter(fn (array $product): bool => $product['pieces'] <= 0)->count(),
            'low_stock' => $this->lowStock()->count(),
        ];
    }

    /** Products at or below their reorder level (LowStockAlertService's rule), with the pieces needed to get back. @return Collection<int, array<string, mixed>> */
    public function lowStock(): Collection
    {
        return $this->products()
            ->filter(fn (array $product): bool => $product['pieces'] <= $product['reorder'])
            ->map(fn (array $product): array => [...$product, 'short' => max($product['reorder'] - $product['pieces'], 0)])
            ->values();
    }

    /**
     * Pieces sold on confirmed, processing and completed orders dated in the last 30 days (today included), less
     * returned pieces, for one product (all members of its pool).
     *
     * @param  array<string, mixed>  $product
     */
    public function soldInLast30Days(array $product): int
    {
        $this->sold ??= OrderItem::query()
            ->whereIn('order_id', Order::query()
                ->whereIn('status', Order::ACCOUNTED_STATUSES)
                ->whereDate('order_date', '>=', LocalTime::now()->subDays(29)->toDateString())
                ->select('orders.id'))
            ->toBase()
            ->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity - coalesce(returned_quantity, 0)) as pieces')
            ->pluck('pieces', 'product_id');

        return (int) collect($product['ids'])->sum(fn (int $id): float => (float) ($this->sold[$id] ?? 0));
    }

    /**
     * One line per category, most money in stock first.
     *
     * @return array<int, array{name: string, products: int, pieces: int, cost_value: float, sale_value: float, profit: float}>
     */
    public function byCategory(bool $byCost): array
    {
        return $this->products()
            ->groupBy(fn (array $product): string => (string) ($product['category'] ?? __('No category')))
            ->map(fn (Collection $set, string|int $name): array => [
                'name' => (string) $name,
                'products' => $set->count(),
                'pieces' => (int) $set->sum('pieces'),
                'cost_value' => round((float) $set->sum('cost_value'), 2),
                'sale_value' => round((float) $set->sum('sale_value'), 2),
                'profit' => round((float) $set->sum('sale_value') - (float) $set->sum('cost_value'), 2),
            ])
            ->sortByDesc($byCost ? 'cost_value' : 'sale_value')
            ->values()
            ->all();
    }

    /**
     * A shared stock pool is one physical stock held by several products: keep the product that owns it, with the
     * highest reorder level of the members so a member that is running low is never hidden.
     *
     * @param  Collection<int, array<string, mixed>>  $products
     * @return Collection<int, array<string, mixed>>
     */
    private function mergePools(Collection $products): Collection
    {
        $pooled = $products->whereNotNull('pool_id')->groupBy('pool_id');

        if ($pooled->isEmpty()) {
            return $products;
        }

        $sources = StockPool::query()->whereIn('id', $pooled->keys()->all())->pluck('source_product_id', 'id');

        $merged = $pooled->map(function (Collection $members, int|string $pool) use ($sources): array {
            $owner = $members->firstWhere('id', (int) ($sources[$pool] ?? 0)) ?? $members->first();

            return [
                ...$owner,
                'ids' => $members->pluck('id')->all(),
                'reorder' => (int) $members->max('reorder'),
            ];
        });

        return $products
            ->whereNull('pool_id')
            ->concat($merged)
            ->sortBy('id')
            ->values();
    }
}
