<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Staff placing an order in the ERP can assign it to an approved reseller
 * (owner request 2026-11-05). The order then belongs to that reseller exactly
 * like one they placed from the portal: it shows in their portal Orders, the
 * profit is booked in their Earnings (pending until delivered) and the invoice
 * is in their store name. The profit rule is the portal's: each line's base
 * price is what the store charges the reseller (the wholesale rate plus the
 * company's reseller cost per unit, or the variation's own price plus it), the
 * order's own unit price is what their customer pays, and the difference is
 * the profit. A line with no wholesale rate has no base price, so it earns
 * nothing -- as in the portal.
 */
class ResellerOrderAssignmentService
{
    /** The company's approved, active resellers -- who an order may be assigned to. */
    public function resellers(): Builder
    {
        return Customer::query()
            ->where('reseller_status', 'approved')
            ->where('is_active', true);
    }

    public function label(Customer $reseller): string
    {
        $name = filled($reseller->business_name) ? $reseller->business_name.' — '.$reseller->name : $reseller->name;

        return filled($reseller->phone) ? "{$name} ({$reseller->phone})" : $name;
    }

    /** Whether a customer id is an approved, active reseller of the current company. */
    public function isAssignable(mixed $customerId): bool
    {
        return filled($customerId) && $this->resellers()->whereKey($customerId)->exists();
    }

    /**
     * Run after the order's items are saved: freezes each line's base price
     * (so the profit cannot drift if prices change later) and books the
     * commission. An order whose reseller turns out not to be an approved one
     * of its company is left unassigned.
     */
    public function stampBasePrices(Order $order, bool $onlyMissing = false): void
    {
        if (! $order->reseller_customer_id) {
            return;
        }

        $reseller = Customer::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->where('reseller_status', 'approved')
            ->whereKey($order->reseller_customer_id)
            ->first();

        if (! $reseller) {
            $order->forceFill(['reseller_customer_id' => null])->save();

            return;
        }

        $rate = ResellerBuyingRate::for($reseller);

        $items = $order->items()->with(['product', 'productVariant'])->get();

        // $onlyMissing: an order that was already the reseller's keeps the base prices it froze; only lines added
        // since (no base price yet) are priced now.
        $items->when($onlyMissing, fn ($items) => $items->whereNull('reseller_base_price'))->each(function (OrderItem $item) use ($rate): void {
            $item->forceFill([
                'reseller_base_price' => $item->product ? ResellerPricing::storeRateFor($item->product, $item->productVariant, $rate) : null,
                'reseller_team_share' => $item->product ? ResellerPricing::teamShare($item->product, $item->productVariant, $rate) : null,
            ])->saveQuietly();
        });

        app(ResellerCommissionService::class)->sync($order->refresh());
    }

    /**
     * Owner rule 2026-11-18: a discount on a reseller's order is the reseller's, so it can never be more than the
     * profit they make on it (what the lines sell for minus what the store charges the reseller for them): any more
     * would come out of the store. Returns that ceiling for the order being edited in the ERP form, or null when no
     * ceiling applies (an order of no reseller, or one paid in advance -- zero condition / own courier -- where the
     * reseller pays the store's price and has no profit line).
     *
     * @param  array<int|string, array<string, mixed>>  $items  the form's item rows (quantity, unit_price, product, variation)
     */
    public function maxDiscount(?Order $record, mixed $resellerId, array $items): ?float
    {
        $resellerId = filled($resellerId) ? (int) $resellerId : null;

        if ($resellerId === null || ($record?->exists && $record->isResellerPrepaid())) {
            return null;
        }

        $profit = collect($this->formLines($items, $resellerId))
            ->filter(fn (array $line): bool => $line['base'] !== null)
            ->sum(fn (array $line): float => ($line['unit_price'] - $line['base']) * $line['quantity']);

        return max(0.0, round($profit, 2));
    }

    /**
     * What the store will charge the reseller for the order as the ERP form has it now: every line's store rate times
     * its quantity, plus the delivery charge (owner request 2026-11-18, so a cost held from the reseller's balance can
     * be checked against the balance before staff's change is saved).
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public function projectedStoreCost(array $items, float $delivery, ?int $resellerId): float
    {
        $products = collect($this->formLines($items, $resellerId))
            ->filter(fn (array $line): bool => $line['base'] !== null)
            ->sum(fn (array $line): float => $line['base'] * $line['quantity']);

        return round($products + max(0.0, $delivery), 2);
    }

    /**
     * The form's item rows with each line's store rate: a line already on the order keeps the cost it froze; a new
     * or changed one is costed at today's store rate (null when its product has none).
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return list<array{quantity: int, unit_price: float, base: ?float}>
     */
    protected function formLines(array $items, ?int $resellerId): array
    {
        $rate = ResellerBuyingRate::for($resellerId ? Customer::query()->find($resellerId) : null);
        $lines = [];

        foreach ($items as $key => $row) {
            $record = str_starts_with((string) $key, 'record-')
                ? OrderItem::withoutGlobalScopes()->find((int) substr((string) $key, 7))
                : null;
            $sameProduct = $record
                && (int) $record->product_id === (int) ($row['product_id'] ?? 0)
                && (int) $record->product_variant_id === (int) ($row['product_variant_id'] ?? 0);
            $base = $sameProduct && $record->reseller_base_price !== null ? (float) $record->reseller_base_price : null;

            if ($base === null && ! $sameProduct && filled($row['product_id'] ?? null)) {
                $product = Product::withoutGlobalScopes()->find((int) $row['product_id']);
                $variant = filled($row['product_variant_id'] ?? null) ? ProductVariant::withoutGlobalScopes()->find((int) $row['product_variant_id']) : null;
                $base = $product ? ResellerPricing::storeRateFor($product, $variant, $rate) : null;
            }

            $lines[] = ['quantity' => (int) ($row['quantity'] ?? 0), 'unit_price' => (float) ($row['unit_price'] ?? 0), 'base' => $base];
        }

        return $lines;
    }

    /**
     * Owner request 2026-11-18: lines of a store-delivered reseller order that never kept the store's rate (a product
     * staff added in the ERP after the order was placed) get it now, and the profit is booked again, so the cost and
     * the profit shown to the reseller cover every product. Only lines whose product has a wholesale rate are
     * priced; the others stay as they are. Returns the lines priced. With $dryRun nothing is written.
     */
    public function repairMissingCosts(Order $order, bool $dryRun = false): int
    {
        if (! $order->reseller_customer_id || $order->isResellerPrepaid()) {
            return 0;
        }

        $rate = ResellerBuyingRate::for($order->reseller);
        $fixed = 0;

        foreach ($order->items()->withoutGlobalScopes()->whereNull('reseller_base_price')->with(['product', 'productVariant'])->get() as $item) {
            $base = $item->product ? ResellerPricing::storeRateFor($item->product, $item->productVariant, $rate) : null;

            if ($base === null) {
                continue;
            }

            $fixed++;

            if (! $dryRun) {
                $item->forceFill([
                    'reseller_base_price' => $base,
                    'reseller_team_share' => ResellerPricing::teamShare($item->product, $item->productVariant, $rate),
                ])->saveQuietly();
            }
        }

        if ($fixed > 0 && ! $dryRun) {
            app(ResellerCommissionService::class)->sync($order->refresh());
            app(\App\Services\AuditLogService::class)->record('reseller_order_costs_repaired', $order, null, ['lines' => $fixed]);
        }

        return $fixed;
    }

    /**
     * Whether staff may still give this order to a reseller, move it to another or take it back. Not once it is
     * finished (delivered, cancelled, returned -- the profit is payable or void and the return charge may be taken),
     * and not for an order the reseller placed from their own portal.
     */
    public function canChangeReseller(Order $order): bool
    {
        return $order->source !== Order::SOURCE_RESELLER_PORTAL
            && ! $order->reseller_own_courier
            && app(ResellerCommissionService::class)->statusFor($order) === ResellerCommission::STATUS_PENDING;
    }

    /**
     * Run after the edit form saved the order (and its items). Giving the order to a reseller, moving it to
     * another one or taking it back re-books the profit for the new owner; an order that stays with its reseller
     * only prices the lines added since.
     */
    public function applyEdit(Order $order, mixed $previousResellerId): void
    {
        $changed = (int) $previousResellerId !== (int) $order->reseller_customer_id;

        if (! $changed && ! $order->reseller_customer_id) {
            return;
        }

        if (! $order->reseller_customer_id) {
            // Taken back: the commission is dropped by the order save; clear the frozen prices so nothing is left behind.
            $order->items()->withoutGlobalScopes()->update(['reseller_base_price' => null, 'reseller_team_share' => null]);
            app(ResellerCommissionService::class)->sync($order->refresh());

            return;
        }

        if ($changed || $this->canChangeReseller($order)) {
            $this->stampBasePrices($order, onlyMissing: ! $changed);
        }
    }

    /** The profit booked for an order, or null when it earns nothing. */
    public function commissionFor(Order $order): ?ResellerCommission
    {
        return ResellerCommission::withoutGlobalScopes()->where('order_id', $order->getKey())->first();
    }
}
