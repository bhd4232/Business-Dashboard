<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderExtraShipment;
use App\Models\Product;
use App\Models\ResellerDepositEntry;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records what was sent to the customer after the order (owner request 2026-11-15): a missing item, a bag, a gift.
 *
 * Rules (owner answers): the record lives under the order; at least one photo or video is required; products picked
 * from the list leave stock; a delivery charge the customer paid is only recorded; one the shop paid is a cost of
 * the order, and on a reseller's order it is taken from the reseller's balance instead; one the reseller paid on
 * their own is recorded and nothing is taken.
 */
class OrderExtraShipmentService
{
    /**
     * @param  array{reason?: string, items?: array<int, array{name?: ?string, product_id?: mixed, product_variant_id?: mixed, quantity?: mixed}>, charge_paid_by?: string, delivery_charge?: mixed, courier_name?: ?string, tracking_id?: ?string, tracking_link?: ?string, sent_on?: mixed, note?: ?string, proofs?: array<int, mixed>}  $data
     */
    public function record(Order $order, array $data, ?User $staff = null, ?Customer $reseller = null): OrderExtraShipment
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($order, $data, $staff, $reseller, $clean): OrderExtraShipment {
            $shipment = OrderExtraShipment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'recorded_by' => $staff?->getKey(),
                'recorded_by_customer_id' => $reseller?->getKey(),
                ...$this->fields($data, $clean),
            ]);

            $this->applyEffects($order, $shipment, $clean, $staff);

            return $shipment->load('items');
        });
    }

    /**
     * Changes a record until the order is delivered (owner rule 2026-11-15). What it had done -- stock taken, the
     * order cost, the reseller's charge -- is undone and done again from the new values, so the books stay right.
     */
    public function update(OrderExtraShipment $shipment, array $data, ?User $staff = null): OrderExtraShipment
    {
        if (! $shipment->isEditable()) {
            throw ValidationException::withMessages(['order' => __('The order is already delivered, so this record can no longer be changed.')]);
        }

        $clean = $this->clean($data);

        return DB::transaction(function () use ($shipment, $data, $staff, $clean): OrderExtraShipment {
            $shipment = OrderExtraShipment::query()->lockForUpdate()->findOrFail($shipment->getKey());
            $order = $shipment->order;

            $this->revokeEffects($shipment);
            $shipment->update($this->fields($data, $clean));
            $this->applyEffects($order, $shipment, $clean, $staff);

            app(AuditLogService::class)->record('order_extra_shipment_changed', $order, null, ['items' => $shipment->load('items')->itemsText()]);

            return $shipment->load('items');
        });
    }

    /** @return array{reason: string, paidBy: string, charge: float, proofs: array<int, array{path: string, type: string}>, items: \Illuminate\Support\Collection} */
    protected function clean(array $data): array
    {
        $reason = (string) ($data['reason'] ?? '');
        $paidBy = (string) ($data['charge_paid_by'] ?? OrderExtraShipment::PAID_BY_NONE);
        $charge = $paidBy === OrderExtraShipment::PAID_BY_NONE ? 0.0 : round((float) ($data['delivery_charge'] ?? 0), 2);
        $proofs = $this->cleanProofs($data['proofs'] ?? []);
        $items = collect($data['items'] ?? [])
            ->map(fn (array $item): array => [
                'name' => trim((string) ($item['name'] ?? '')),
                'product_id' => filled($item['product_id'] ?? null) ? (int) $item['product_id'] : null,
                'product_variant_id' => filled($item['product_variant_id'] ?? null) ? (int) $item['product_variant_id'] : null,
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
            ])
            ->filter(fn (array $item): bool => $item['name'] !== '' || $item['product_id'] !== null)
            ->values();

        if (! array_key_exists($reason, OrderExtraShipment::REASONS)) {
            throw ValidationException::withMessages(['reason' => __('Choose why this is being sent.')]);
        }

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => __('Add what is being sent.')]);
        }

        if ($proofs === []) {
            throw ValidationException::withMessages(['proofs' => __('Add at least one photo or video as proof.')]);
        }

        if (! array_key_exists($paidBy, OrderExtraShipment::PAID_BY) || ($paidBy !== OrderExtraShipment::PAID_BY_NONE && $charge <= 0)) {
            throw ValidationException::withMessages(['delivery_charge' => __('Enter the delivery charge, or choose "No delivery charge".')]);
        }

        return compact('reason', 'paidBy', 'charge', 'proofs', 'items');
    }

    /** @return array<string, mixed> */
    protected function fields(array $data, array $clean): array
    {
        return [
            'reason' => $clean['reason'],
            'charge_paid_by' => $clean['paidBy'],
            'delivery_charge' => $clean['charge'],
            'courier_name' => $this->text($data['courier_name'] ?? null),
            'tracking_id' => $this->text($data['tracking_id'] ?? null),
            'tracking_link' => $this->text($data['tracking_link'] ?? null),
            'sent_on' => $data['sent_on'] ?? now()->toDateString(),
            'note' => $this->text($data['note'] ?? null),
            'proofs' => $clean['proofs'],
            'reseller_charged' => 0,
            'order_cost_id' => null,
            'reseller_deposit_entry_id' => null,
        ];
    }

    /** Items, stock, and the delivery charge's cost or reseller charge. Stock is taken only when staff record it. */
    protected function applyEffects(Order $order, OrderExtraShipment $shipment, array $clean, ?User $staff): void
    {
        $paidBy = $clean['paidBy'];
        $charge = $clean['charge'];
        $reason = $clean['reason'];

        foreach ($clean['items'] as $item) {
            $shipment->items()->create([
                'company_id' => $order->company_id,
                'product_id' => $item['product_id'],
                'product_variant_id' => $item['product_variant_id'],
                'name' => $item['name'] !== '' ? $item['name'] : (string) Product::query()->whereKey($item['product_id'])->value('name'),
                'quantity' => $item['quantity'],
            ]);

            // A product picked from the list leaves stock (a bag or gift typed by name does not).
            if ($item['product_id'] !== null && $staff !== null) {
                (new StockMovement([
                    'company_id' => $order->company_id,
                    'warehouse_id' => $order->warehouse_id ?: Warehouse::defaultIdForCompany((int) $order->company_id),
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'type' => 'sale',
                    'reference_type' => OrderExtraShipment::class,
                    'reference_id' => $shipment->getKey(),
                    'quantity' => $item['quantity'],
                    'note' => "Extra shipment for invoice {$order->order_number}",
                ]))->save();
            }
        }

        if ($paidBy === OrderExtraShipment::PAID_BY_SHOP && $charge > 0) {
            if (filled($order->reseller_customer_id)) {
                $entry = ResellerDepositEntry::query()->create([
                    'company_id' => $order->company_id,
                    'customer_id' => $order->reseller_customer_id,
                    'order_id' => $order->getKey(),
                    'type' => ResellerDepositEntry::TYPE_EXTRA_SHIPMENT,
                    'amount' => -$charge,
                    'note' => 'Delivery charge of an extra shipment on invoice '.$order->order_number,
                    'created_by' => $staff?->getKey(),
                ]);
                $shipment->forceFill(['reseller_charged' => $charge, 'reseller_deposit_entry_id' => $entry->getKey()])->save();
            } else {
                $cost = $order->costs()->create([
                    'company_id' => $order->company_id,
                    'cost_head' => OrderCost::HEAD_EXTRA_SHIPMENT,
                    'amount' => $charge,
                    'note' => OrderExtraShipment::REASONS[$reason].': '.$shipment->load('items')->itemsText(),
                ]);
                $shipment->forceFill(['order_cost_id' => $cost->getKey()])->save();
            }
        }

        app(AuditLogService::class)->record('order_extra_shipment_recorded', $order, null, [
            'reason' => $reason,
            'items' => $shipment->load('items')->itemsText(),
            'charge_paid_by' => $paidBy,
            'delivery_charge' => $charge,
        ]);
    }

    /** Takes back what the record did: its items, the stock, the order cost and the reseller's charge. */
    protected function revokeEffects(OrderExtraShipment $shipment): void
    {
        StockMovement::query()
            ->where('reference_type', OrderExtraShipment::class)
            ->where('reference_id', $shipment->getKey())
            ->get()
            ->each
            ->delete();

        if ($shipment->order_cost_id) {
            OrderCost::query()->whereKey($shipment->order_cost_id)->delete();
        }

        if ($shipment->reseller_deposit_entry_id) {
            ResellerDepositEntry::withoutGlobalScopes()->whereKey($shipment->reseller_deposit_entry_id)->delete();
        }

        $shipment->items()->delete();
    }

    /**
     * The files an upload field returns, as [{path, type}] (image or video), blanks dropped.
     *
     * @return array<int, array{path: string, type: string}>
     */
    protected function cleanProofs(mixed $files): array
    {
        return collect(is_array($files) ? $files : [$files])
            ->filter(fn ($file): bool => is_string($file) && trim($file) !== '')
            ->map(fn (string $path): array => [
                'path' => $path,
                'type' => preg_match('/\.(mp4|mov|webm|m4v|3gp)$/i', $path) ? 'video' : 'image',
            ])
            ->values()
            ->all();
    }

    protected function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
