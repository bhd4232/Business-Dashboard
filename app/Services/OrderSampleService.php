<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderSample;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Samples a wholesale customer took, or was sent, with an order (owner requests 2026-11-28 and 2026-11-29).
 *
 * What a record does to the books (the owner said a sample that leaves the shop leaves stock):
 * - every product picked from the list leaves stock (a "sale" movement against the order's warehouse, tied to the record);
 *   a line typed by name (a brochure, a bag) does not;
 * - those products' cost (cost price x quantity) is booked as the order's "Sample Product Cost", so the order's profit shows
 *   what the sample cost;
 * - a sample that went by courier keeps the courier, the parcel / tracking ID and link; its delivery charge is only
 *   recorded when the customer paid it, and is the order's "Sample Delivery Cost" when the shop paid it.
 *
 * Changing a record gives all of that back and books it again from the new values; moving it to Trash gives it back; Restore
 * books it again (refused while the stock is short).
 */
class OrderSampleService
{
    /**
     * @param  array<string, mixed>  $data  the form of a sample (see SamplesRelationManager)
     */
    public function record(Order $order, array $data, ?User $staff = null): OrderSample
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($order, $clean, $staff): OrderSample {
            $this->assertStockFor($order, $clean['items']);

            $sample = OrderSample::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'recorded_by' => $staff?->getKey(),
                ...$clean['fields'],
            ]);

            $this->applyEffects($order, $sample, $staff);

            app(AuditLogService::class)->record('order_sample_recorded', $order, null, ['items' => $sample->itemsText(), 'handed_over' => $sample->handed_over]);

            return $sample->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(OrderSample $sample, array $data, ?User $staff = null): OrderSample
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($sample, $clean, $staff): OrderSample {
            $sample = OrderSample::query()->lockForUpdate()->findOrFail($sample->getKey());
            $order = $sample->order;

            $this->revokeEffects($sample);
            $this->assertStockFor($order, $clean['items']);
            $sample->update($clean['fields']);
            $this->applyEffects($order, $sample, $staff);

            app(AuditLogService::class)->record('order_sample_changed', $order, null, ['items' => $sample->itemsText()]);

            return $sample->refresh();
        });
    }

    /**
     * Stock first: every product line must be in stock, or nothing is saved and the message names the products that are short.
     *
     * @param  array<int, array{product_id?: int|null, name?: string, quantity?: int}>  $items
     */
    public function assertStockFor(?Order $order, array $items): void
    {
        $lines = collect($items)->filter(fn (array $line): bool => filled($line['product_id'] ?? null))->values()->all();

        if ($lines === [] || ! $order) {
            return;
        }

        $short = app(OrderStockCheckService::class)->shortages($lines, null, $this->warehouseId($order));

        if ($short === []) {
            return;
        }

        throw ValidationException::withMessages([
            'items' => collect($short)
                ->map(fn (array $line): string => $line['name'].': '.__('needed :ordered, in stock :available', ['ordered' => $line['ordered'], 'available' => $line['available']]))
                ->prepend(__('Not enough stock for this sample.'))
                ->implode(' · '),
        ]);
    }

    /** Takes the products out of stock and books the costs. Used on a new record and when one is restored from Trash. */
    public function applyEffects(Order $order, OrderSample $sample, ?User $staff = null): void
    {
        $goodsCost = 0.0;

        foreach ($sample->items ?? [] as $line) {
            $productId = filled($line['product_id'] ?? null) ? (int) $line['product_id'] : null;

            if ($productId === null) {
                continue;
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));

            (new StockMovement([
                'company_id' => $order->company_id,
                'warehouse_id' => $this->warehouseId($order),
                'product_id' => $productId,
                'type' => 'sale',
                'reason' => 'Sample',
                'reference_type' => OrderSample::class,
                'reference_id' => $sample->getKey(),
                'quantity' => $quantity,
                'note' => "Sample for invoice {$order->order_number}",
            ]))->save();

            $goodsCost += $quantity * (float) Product::query()->whereKey($productId)->value('cost_price');
        }

        $goodsCost = round($goodsCost, 2);
        $attributes = ['goods_cost' => $goodsCost, 'goods_cost_id' => null, 'delivery_cost_id' => null];

        if ($goodsCost > 0) {
            $attributes['goods_cost_id'] = $order->costs()->create([
                'company_id' => $order->company_id,
                'cost_head' => OrderCost::HEAD_SAMPLE_GOODS,
                'amount' => $goodsCost,
                'note' => __('Sample').': '.$sample->itemsText(),
            ])->getKey();
        }

        if ($sample->charge_paid_by === OrderSample::PAID_BY_SHOP && (float) $sample->delivery_charge > 0) {
            $attributes['delivery_cost_id'] = $order->costs()->create([
                'company_id' => $order->company_id,
                'cost_head' => OrderCost::HEAD_SAMPLE_DELIVERY,
                'amount' => $sample->delivery_charge,
                'note' => __('Sample').': '.$sample->itemsText(),
            ])->getKey();
        }

        $sample->forceFill($attributes)->saveQuietly();
    }

    /** Gives back what the record did: the stock and the two order costs. */
    public function revokeEffects(OrderSample $sample): void
    {
        StockMovement::query()
            ->where('reference_type', OrderSample::class)
            ->where('reference_id', $sample->getKey())
            ->get()
            ->each
            ->delete();

        OrderCost::query()->whereIn('id', array_filter([$sample->goods_cost_id, $sample->delivery_cost_id]))->delete();

        $sample->forceFill(['goods_cost_id' => null, 'delivery_cost_id' => null])->saveQuietly();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: array<int, array{product_id: int|null, name: string, quantity: int}>, fields: array<string, mixed>}
     */
    protected function clean(array $data): array
    {
        $items = OrderSample::normalizeItems((array) ($data['items'] ?? []));

        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Add what was given.')]);
        }

        $handedOver = (string) ($data['handed_over'] ?? OrderSample::HANDED_OVER_OFFICE);

        if (! array_key_exists($handedOver, OrderSample::HANDED_OVER)) {
            $handedOver = OrderSample::HANDED_OVER_OFFICE;
        }

        $sent = $handedOver === OrderSample::HANDED_OVER_SENT;
        $paidBy = $sent ? (string) ($data['charge_paid_by'] ?? OrderSample::PAID_BY_NONE) : OrderSample::PAID_BY_NONE;
        $charge = $paidBy === OrderSample::PAID_BY_NONE ? 0.0 : round((float) ($data['delivery_charge'] ?? 0), 2);

        if (! array_key_exists($paidBy, OrderSample::PAID_BY) || ($paidBy !== OrderSample::PAID_BY_NONE && $charge <= 0)) {
            throw ValidationException::withMessages(['delivery_charge' => __('Enter the delivery charge, or choose "No delivery charge".')]);
        }

        return [
            'items' => $items,
            'fields' => [
                'given_on' => $data['given_on'] ?? now()->toDateString(),
                'handed_over' => $handedOver,
                'taken_by' => $this->text($data['taken_by'] ?? null),
                'courier_name' => $sent ? $this->text($data['courier_name'] ?? null) : null,
                'tracking_id' => $sent ? $this->text($data['tracking_id'] ?? null) : null,
                'tracking_link' => $sent ? $this->text($data['tracking_link'] ?? null) : null,
                'charge_paid_by' => $paidBy,
                'delivery_charge' => $charge,
                'items' => $items,
                'note' => $this->text($data['note'] ?? null),
            ],
        ];
    }

    protected function warehouseId(Order $order): int
    {
        return (int) ($order->warehouse_id ?: Warehouse::defaultIdForCompany((int) $order->company_id));
    }

    protected function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
