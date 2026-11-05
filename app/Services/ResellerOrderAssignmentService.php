<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ResellerCommission;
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

        $costPerUnit = (float) ($order->company?->storefrontSetting?->reseller_cost_per_unit ?? 0);

        $items = $order->items()->with(['product', 'productVariant'])->get();

        // $onlyMissing: an order that was already the reseller's keeps the base prices it froze; only lines added
        // since (no base price yet) are priced now.
        $items->when($onlyMissing, fn ($items) => $items->whereNull('reseller_base_price'))->each(function (OrderItem $item) use ($costPerUnit): void {
            $base = $item->productVariant
                ? $item->productVariant->resellerCost($costPerUnit)
                : ($item->product ? ResellerPricing::basePrice($item->product, $costPerUnit) : null);

            $item->forceFill(['reseller_base_price' => $base])->saveQuietly();
        });

        app(ResellerCommissionService::class)->sync($order->refresh());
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
            $order->items()->withoutGlobalScopes()->update(['reseller_base_price' => null]);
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
