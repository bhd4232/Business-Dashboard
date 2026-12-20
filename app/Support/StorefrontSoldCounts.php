<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * The "Sold: 24 / 80" bar of the Market Hub deals cards (owner decision 2026-12-20, design item 3;
 * docs/storefront-redesign/DESIGN.md §0). Sold = the units on the product's orders that count as sales
 * (Order::ACCOUNTED_STATUSES: confirmed, processing, completed), less what was returned. The bar's total = sold + the
 * stock now. One query for all the cards.
 */
final class StorefrontSoldCounts
{
    /**
     * Sets `mh_sold` (int) and `mh_sold_total` (int) on each product.
     *
     * @param  Collection<int, Product>  $products
     */
    public static function apply(Collection $products): void
    {
        $ids = $products->map(fn (Product $product): int => (int) $product->getKey())->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $sold = OrderItem::query()
            ->whereIn('order_items.product_id', $ids)
            ->whereHas('order', fn ($orders) => $orders->whereIn('status', Order::ACCOUNTED_STATUSES))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.quantity - COALESCE(order_items.returned_quantity, 0)) as sold')
            ->pluck('sold', 'product_id');

        $products->each(function (Product $product) use ($sold): void {
            $units = max(0, (int) ($sold[$product->getKey()] ?? 0));
            $product->setAttribute('mh_sold', $units);
            $product->setAttribute('mh_sold_total', $units + max(0, (int) $product->stock));
        });
    }
}
