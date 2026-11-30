<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Saves the "Create New Order" popup of the phone bottom bar as a draft order while it is being filled in
 * (owner request 2026-11-28), so an order is not lost when the popup is closed by mistake.
 *
 * - It starts as soon as the popup has a customer and at least one product, and follows every later change.
 * - It is a real order with the status Draft, so it shows up in Orders and can be opened and finished from there.
 *   A draft takes nothing from stock and books no money.
 * - The customer is not told anything (Order::$suppressPlacedNotifications): the order is not placed yet.
 * - Pressing Create Order in the popup removes this draft just before the real order is made with the form's own
 *   data, so the order goes through exactly the same steps as any other new order and is not there twice.
 *
 * Only the draft's own columns are kept: the paid amount and the payment account are not copied (a draft books no
 * money), they are on the form when the order is finished.
 */
class OrderPopupDraftService
{
    /** Order columns of the popup form that a draft keeps as typed. */
    private const KEPT_COLUMNS = [
        'order_number', 'order_date', 'warehouse_id', 'delivery_method',
        'shipping_zone', 'shipping_fee', 'packaging_fee', 'discount', 'vat', 'note',
    ];

    /** A popup draft is never older than this when it is found again by its id (a safety net, not a rule). */
    private const MAX_AGE_HOURS = 24;

    /**
     * A popup state is worth saving once it has a customer and at least one line with a product.
     *
     * @param  array<string, mixed>  $state  the raw state of the popup's form
     */
    public function isReady(array $state): bool
    {
        return filled($state['customer_id'] ?? null) && $this->lines($state) !== [];
    }

    /**
     * What a saved draft would hold, as a short fingerprint: the popup saves again only when it changed.
     *
     * @param  array<string, mixed>  $state
     */
    public function fingerprint(array $state): string
    {
        return md5(json_encode([
            'customer_id' => $state['customer_id'] ?? null,
            'lines' => $this->lines($state),
            'columns' => array_intersect_key($state, array_flip(self::KEPT_COLUMNS)),
        ]) ?: '');
    }

    /** The draft with this id, only when it is still an untouched popup draft of this company. */
    public function find(?int $id): ?Order
    {
        if (! $id) {
            return null;
        }

        $order = Order::query()->whereKey($id)->first();

        if (! $order
            || $order->status !== Order::STATUS_DRAFT
            || $order->source !== Order::SOURCE_ADMIN
            || $order->entered_at === null
            || $order->entered_at->lt(now()->subHours(self::MAX_AGE_HOURS))
        ) {
            return null;
        }

        return $order;
    }

    /**
     * Creates the draft, or brings the one with this id up to date. Returns null when the state is not ready.
     *
     * @param  array<string, mixed>  $state
     */
    public function save(array $state, ?int $draftId): ?Order
    {
        if (! $this->isReady($state)) {
            return null;
        }

        return DB::transaction(function () use ($state, $draftId): Order {
            $order = $this->find($draftId) ?? new Order;

            $data = array_filter(
                array_intersect_key($state, array_flip(self::KEPT_COLUMNS)),
                static fn ($value): bool => filled($value),
            );

            $order->forceFill([
                ...$data,
                'customer_id' => (int) $state['customer_id'],
                'status' => Order::STATUS_DRAFT,
                'source' => Order::SOURCE_ADMIN,
            ]);

            $order->suppressPlacedNotifications = true;
            $order->save();

            $this->syncLines($order, $this->lines($state));

            return $order;
        });
    }

    /** Removes a popup draft quietly (its lines first); used right before the real order is made. */
    public function discard(?int $draftId): void
    {
        $order = $this->find($draftId);

        if (! $order) {
            return;
        }

        DB::transaction(function () use ($order): void {
            $order->items()->get()->each->delete();
            $order->forceDelete();
        });
    }

    /**
     * The lines of the popup that can be saved: a product that exists (and is active), a quantity of at least one and
     * a price (the product's selling price when none was typed).
     *
     * @param  array<string, mixed>  $state
     * @return array<int, array<string, mixed>>
     */
    private function lines(array $state): array
    {
        $lines = [];

        foreach ((array) ($state['items'] ?? []) as $item) {
            $productId = (int) ($item['product_id'] ?? 0);

            if ($productId <= 0) {
                continue;
            }

            $product = Product::query()->where('is_active', true)->find($productId);

            if (! $product) {
                continue;
            }

            $price = is_numeric($item['unit_price'] ?? null) ? (float) $item['unit_price'] : (float) $product->selling_price;

            $lines[] = [
                'product_id' => $productId,
                'product_variant_id' => filled($item['product_variant_id'] ?? null) ? (int) $item['product_variant_id'] : null,
                'variant_label' => filled($item['variant_label'] ?? null) ? (string) $item['variant_label'] : null,
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'unit_price' => $price,
            ];
        }

        return $lines;
    }

    /**
     * Makes the order's lines match the popup: lines are updated in place, missing ones are added and surplus ones removed.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function syncLines(Order $order, array $lines): void
    {
        $existing = $order->items()->orderBy('id')->get()->values();

        foreach ($lines as $index => $line) {
            /** @var OrderItem|null $item */
            $item = $existing->get($index);

            if ($item) {
                $item->fill($line);

                if ($item->isDirty()) {
                    $item->save();
                }

                continue;
            }

            $order->items()->create($line);
        }

        $existing->slice(count($lines))->each->delete();
    }
}
