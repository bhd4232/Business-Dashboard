<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontCartRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 1: turn one of the reseller's own incomplete orders (an abandoned
 * storefront cart from their store) into a full order, in one click.
 *
 * Safety rules:
 * - The cart row is re-read inside a transaction with lockForUpdate and
 *   must belong to this reseller; another reseller's record is a 404.
 * - Duplicate guard: a record that is already converted (or already has a
 *   recovered order) can never be converted again, so a double click or
 *   two open tabs cannot create two orders.
 * - The order itself is created by ResellerOrderPlacementService, which
 *   re-checks the catalog, stock and current prices at convert time --
 *   the cart's old prices are never trusted. If anything is no longer
 *   sellable it throws and the cart record is left untouched.
 */
class ResellerIncompleteOrderService
{
    public function __construct(
        protected ResellerOrderPlacementService $placement,
    ) {}

    public function convert(Customer $reseller, StorefrontCartRecord $record): Order
    {
        abort_unless($reseller->isApprovedReseller(), 403);

        return DB::transaction(function () use ($reseller, $record): Order {
            /** @var StorefrontCartRecord|null $locked */
            $locked = StorefrontCartRecord::query()
                ->whereKey($record->getKey())
                ->where('reseller_customer_id', $reseller->getKey())
                ->lockForUpdate()
                ->first();

            // Not this reseller's record (or gone): say nothing about it.
            abort_if($locked === null, 404);

            if ($locked->status === StorefrontCartRecord::STATUS_CONVERTED || $locked->recovered_order_id !== null) {
                throw ValidationException::withMessages([
                    'incomplete_order' => __('This incomplete order has already been turned into an order.'),
                ]);
            }

            $name = trim((string) $locked->customer_name);
            $phone = trim((string) $locked->phone);
            $address = trim((string) $locked->address);

            if ($name === '' || $phone === '' || $address === '') {
                throw ValidationException::withMessages([
                    'incomplete_order' => __('This incomplete order has no customer name, phone or address yet, so it cannot be turned into an order. Contact the customer first.'),
                ]);
            }

            $lines = collect($locked->items ?? [])
                ->filter(fn ($item): bool => is_array($item)
                    && (int) ($item['product_id'] ?? 0) > 0
                    && (int) ($item['quantity'] ?? 0) > 0)
                ->map(fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'variant_id' => ! empty($item['variant_id']) ? (int) $item['variant_id'] : null,
                    'quantity' => (int) $item['quantity'],
                ])
                ->values()
                ->all();

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'incomplete_order' => __('This incomplete order has no products, so it cannot be turned into an order.'),
                ]);
            }

            // Reuses the portal order rules: own catalog only, stock and
            // current price re-checked, buyer found/created by phone,
            // reseller_customer_id stamped on the order.
            $order = $this->placement->place($reseller, [
                'name' => $name,
                'phone' => $phone,
                'address' => $address,
                'note' => null,
            ], $lines);

            $locked->markConverted($order);

            return $order;
        });
    }
}
