<?php

namespace App\Support;

use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * How an order's lines are laid out on the invoice and the order summary card (owner request 2026-12-12).
 *
 * A variable product ordered in two or more variations is one group: the product's name (and picture) once, then one
 * row per variation that shows only the variation's name. Every other line (a plain product, or a variable product
 * with a single variation, which keeps its variation under the name) stays a row of its own.
 */
class OrderItemGroups
{
    /**
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{kind: 'single', item: OrderItem}|array{kind: 'group', item: OrderItem, items: list<OrderItem>}>
     */
    public static function for(Collection $items): array
    {
        $byProduct = $items
            ->filter(fn (OrderItem $item): bool => filled($item->variant_label) && $item->product_id)
            ->groupBy('product_id')
            ->filter(fn (Collection $lines): bool => $lines->count() >= 2);

        $entries = [];
        $placed = [];

        foreach ($items as $item) {
            $lines = $byProduct->get($item->product_id);

            if (! $lines || ! filled($item->variant_label)) {
                $entries[] = ['kind' => 'single', 'item' => $item];

                continue;
            }

            if (isset($placed[$item->product_id])) {
                continue;
            }

            $placed[$item->product_id] = true;
            $entries[] = ['kind' => 'group', 'item' => $lines->first(), 'items' => $lines->values()->all()];
        }

        return $entries;
    }
}
