<?php

namespace App\Services;

use App\Models\CourierReturn;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Checking returned goods back in (owner decision 2026-10-15: they stay out of stock until staff have looked at
 * them). Shared by the order page action (`PutReturnedGoodsBackInStockAction`) and the Scan returns page, so both
 * work the same way: staff enter how many pieces are fine (a "Return" movement tied to the order puts them back
 * on the shelf) and how many came back damaged (booked as a Return and straight away written off as a
 * customer-return "Damage": on-hand stock does not change, the pieces appear in the damage totals). Pieces that are
 * not entered stay on the list, so it can be done in parts, and it never takes more than was sold.
 */
class ReturnedGoodsService
{
    /**
     * One entry per item still waiting to be checked.
     *
     * @return list<array{item: OrderItem, label: string, sold: int, back: int, remaining: int}>
     */
    public function lines(Order $order): array
    {
        if (! $order->keepsStockOutUntilGoodsAreChecked()) {
            return [];
        }

        // Only items whose sale is still in the stock ledger have anything to check.
        $soldMovements = StockMovement::query()
            ->where('type', 'sale')
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->getKey())
            ->get(['product_id', 'product_variant_id', 'quantity'])
            ->groupBy(fn (StockMovement $movement): string => $movement->product_id.':'.($movement->product_variant_id ?? 0))
            ->map(fn ($group): int => (int) $group->sum(fn (StockMovement $movement): int => abs((int) $movement->quantity)));
        $returned = $order->returnedQuantities();

        return $order->items()->with(['product', 'productVariant'])->get()
            ->groupBy(fn (OrderItem $item): string => $item->product_id.':'.($item->product_variant_id ?? 0))
            ->map(function ($items, string $key) use ($soldMovements, $returned): ?array {
                /** @var OrderItem $first */
                $first = $items->first();
                $sold = (int) ($soldMovements[$key] ?? 0);
                $back = (int) ($returned[$key] ?? 0);
                $remaining = max(0, $sold - $back);

                if ($remaining < 1) {
                    return null;
                }

                return [
                    'item' => $first,
                    'label' => trim(($first->product?->name ?? '#'.$first->product_id).($first->variant_label ? ' ('.$first->variant_label.')' : '')),
                    'sold' => $sold,
                    'back' => $back,
                    'remaining' => $remaining,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Books what staff counted. $data holds `good_<item id>` and `damaged_<item id>` for every line. The amounts are
     * worked out inside a transaction so two clicks cannot both take the same pieces, and are capped at what is
     * still to check.
     *
     * @param  array<string, mixed>  $data
     * @return array{good: int, damaged: int}
     */
    public function checkIn(Order $record, array $data): array
    {
        $good = 0;
        $damaged = 0;

        DB::transaction(function () use ($record, $data, &$good, &$damaged): void {
            $order = Order::query()->lockForUpdate()->findOrFail($record->getKey());

            foreach ($this->lines($order) as $line) {
                $key = $line['item']->getKey();
                $goodQuantity = min(max((int) ($data['good_'.$key] ?? 0), 0), $line['remaining']);
                $damagedQuantity = min(max((int) ($data['damaged_'.$key] ?? 0), 0), $line['remaining'] - $goodQuantity);

                if ($goodQuantity > 0) {
                    $this->record($order, $line['item'], 'return', $goodQuantity, "Returned goods checked: invoice {$order->order_number}");
                    $good += $goodQuantity;
                }

                if ($damagedQuantity > 0) {
                    // Booked in and straight out again: the shelf is unchanged, the damage is counted.
                    $this->record($order, $line['item'], 'return', $damagedQuantity, "Returned goods checked (damaged): invoice {$order->order_number}");
                    $this->record($order, $line['item'], 'damage', $damagedQuantity, "Customer returned it damaged: invoice {$order->order_number}", [
                        'reason' => "Customer return: invoice {$order->order_number}",
                        'damage_source' => StockMovement::DAMAGE_SOURCE_CUSTOMER_RETURN,
                    ]);
                    $damaged += $damagedQuantity;
                }
            }
        });

        return ['good' => $good, 'damaged' => $damaged];
    }

    /**
     * The courier's parcel is physically back: close the open return records of this order's bookings. Run when
     * staff have checked in the goods (nothing left to check) or confirmed a parcel that has no stock to check
     * (a cancelled order whose stock was released when it was cancelled).
     */
    public function markParcelReceived(Order $order, ?string $note = null): int
    {
        $returns = CourierReturn::query()
            ->whereIn('courier_booking_id', $order->courierBookings()->pluck('id'))
            ->whereIn('status', CourierReturn::OPEN_STATUSES)
            ->get();

        foreach ($returns as $return) {
            $return->forceFill([
                'status' => CourierReturn::STATUS_RECEIVED,
                'resolved_at' => now(),
                'note' => $note ?? $return->note,
            ])->save();
        }

        return $returns->count();
    }

    /** @param array<string, mixed> $extra */
    protected function record(Order $order, OrderItem $item, string $type, int $quantity, string $note, array $extra = []): void
    {
        StockMovement::query()->create([
            'company_id' => $order->company_id,
            'warehouse_id' => $order->warehouse_id,
            'product_id' => $item->product_id,
            'product_variant_id' => $item->product_variant_id,
            'type' => $type,
            'quantity' => $quantity,
            'reference_type' => Order::class,
            'reference_id' => $order->getKey(),
            'note' => $note,
        ] + $extra);
    }
}
