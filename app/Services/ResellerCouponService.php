<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Order;
use App\Models\ResellerCoupon;
use App\Models\ResellerCouponRedemption;
use App\Models\StorefrontPayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Phase 2 reseller coupons.
 *
 * Money rule (owner decision 2026-12-22): the discount is the reseller's
 * own -- it comes off their profit/commission, never off ZamZam's base
 * price. That is already how an order discount behaves
 * (ResellerCommissionService subtracts orders.discount from the
 * reseller's sales, base unchanged), so a coupon only has to land in
 * orders.discount; nothing here touches commission directly, which also
 * means it can never be deducted twice. A cancelled/returned order earns
 * no commission at all (existing rule) and gives the coupon use back.
 *
 * No fixed maximum percentage was set, so the safe cap is the reseller's
 * own margin on the order: the discount can take their profit to zero,
 * never below it, and never below the base amount ZamZam is owed.
 */
class ResellerCouponService
{
    /** How long an online-payment reservation holds one use. */
    public const RESERVATION_MINUTES = 120;

    public function tableExists(): bool
    {
        return Schema::hasTable('reseller_coupons');
    }

    /**
     * The reseller's margin on these priced cart lines: what they sell at
     * minus the base price, over the lines that carry a base price (the
     * same lines commission is worked out on).
     */
    public function marginForItems(Collection $items): float
    {
        return round((float) $items
            ->filter(fn (array $item): bool => ($item['reseller_base_price'] ?? null) !== null)
            ->sum(fn (array $item): float => max(0.0, (float) $item['unit_price'] - (float) $item['reseller_base_price']) * (int) $item['quantity']), 2);
    }

    /** The reseller-priced subtotal the percentage is taken from. */
    public function pricedSubtotal(Collection $items): float
    {
        return round((float) $items
            ->filter(fn (array $item): bool => ($item['reseller_base_price'] ?? null) !== null)
            ->sum(fn (array $item): float => (float) $item['unit_price'] * (int) $item['quantity']), 2);
    }

    /**
     * Check a code for this reseller's store and work out the discount,
     * without using it up. Returns null when no code was entered.
     *
     * @return array{coupon: ResellerCoupon, amount: float}|null
     *
     * @throws ValidationException when the code cannot be used here
     */
    public function quote(Company $company, ?int $resellerId, ?string $code, Collection $items): ?array
    {
        $code = ResellerCoupon::normalizeCode($code);

        if ($code === '') {
            return null;
        }

        if (! $resellerId || ! $this->tableExists()) {
            throw ValidationException::withMessages([
                'coupon_code' => __('This coupon code is not valid in this store.'),
            ]);
        }

        $coupon = ResellerCoupon::withoutGlobalScopes()
            ->where('company_id', $company->getKey())
            ->where('reseller_customer_id', $resellerId)
            ->where('code', $code)
            ->first();

        if (! $coupon) {
            throw ValidationException::withMessages([
                'coupon_code' => __('This coupon code is not valid in this store.'),
            ]);
        }

        return ['coupon' => $coupon, 'amount' => $this->amountFor($coupon, $items)];
    }

    /**
     * The discount this coupon gives on these lines, capped at the
     * reseller's margin. Throws when the coupon is off, out of its dates,
     * used up, or worth nothing on this cart.
     */
    public function amountFor(ResellerCoupon $coupon, Collection $items): float
    {
        $this->assertUsable($coupon);

        $raw = $coupon->type === ResellerCoupon::TYPE_FIXED
            ? (float) $coupon->value
            : $this->pricedSubtotal($items) * (float) $coupon->value / 100;

        $amount = round(min($raw, $this->marginForItems($items)), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'coupon_code' => __('This coupon gives no discount on this order.'),
            ]);
        }

        return $amount;
    }

    protected function assertUsable(ResellerCoupon $coupon): void
    {
        if (! $coupon->is_active
            || ($coupon->starts_at && $coupon->starts_at->isFuture())
            || ($coupon->expires_at && $coupon->expires_at->isPast())) {
            throw ValidationException::withMessages([
                'coupon_code' => __('This coupon code is not valid in this store.'),
            ]);
        }

        if ($coupon->usage_limit !== null && $coupon->usedCount() >= $coupon->usage_limit) {
            throw ValidationException::withMessages([
                'coupon_code' => __('This coupon has already been used up.'),
            ]);
        }
    }

    /**
     * Take one use for an order being created now (COD / manual payment).
     * Runs inside the caller's transaction; the coupon row is locked so
     * two simultaneous checkouts cannot both pass the usage limit.
     */
    public function redeemForOrder(Company $company, ?int $resellerId, ?string $code, Collection $items, Order $order): float
    {
        $quote = $this->quote($company, $resellerId, $code, $items);

        if (! $quote) {
            return 0.0;
        }

        $coupon = ResellerCoupon::withoutGlobalScopes()->lockForUpdate()->findOrFail($quote['coupon']->getKey());
        // Re-check under the lock: the limit may have filled since quote().
        $amount = $this->amountFor($coupon, $items);

        ResellerCouponRedemption::withoutGlobalScopes()->create([
            'company_id' => $company->getKey(),
            'reseller_coupon_id' => $coupon->getKey(),
            'reseller_customer_id' => $resellerId,
            'order_id' => $order->getKey(),
            'amount' => $amount,
            'status' => ResellerCouponRedemption::STATUS_APPLIED,
        ]);

        return $amount;
    }

    /**
     * Hold one use while an online payment is in flight, so the customer
     * who already paid the discounted total is never told at placement
     * time that the coupon ran out. The reservation expires on its own
     * if the payment is abandoned.
     */
    public function reserveForPayment(Company $company, ?int $resellerId, ?string $code, Collection $items, StorefrontPayment $payment): float
    {
        $quote = $this->quote($company, $resellerId, $code, $items);

        if (! $quote) {
            return 0.0;
        }

        return DB::transaction(function () use ($company, $resellerId, $items, $payment, $quote): float {
            $coupon = ResellerCoupon::withoutGlobalScopes()->lockForUpdate()->findOrFail($quote['coupon']->getKey());
            $amount = $this->amountFor($coupon, $items);

            ResellerCouponRedemption::withoutGlobalScopes()->create([
                'company_id' => $company->getKey(),
                'reseller_coupon_id' => $coupon->getKey(),
                'reseller_customer_id' => $resellerId,
                'storefront_payment_id' => $payment->getKey(),
                'amount' => $amount,
                'status' => ResellerCouponRedemption::STATUS_RESERVED,
                'expires_at' => now()->addMinutes(self::RESERVATION_MINUTES),
            ]);

            return $amount;
        });
    }

    /** The paid checkout became an order: its reservation is now the use. */
    public function attachReservationToOrder(StorefrontPayment $payment, Order $order): void
    {
        if (! $this->tableExists()) {
            return;
        }

        ResellerCouponRedemption::withoutGlobalScopes()
            ->where('storefront_payment_id', $payment->getKey())
            ->where('status', ResellerCouponRedemption::STATUS_RESERVED)
            ->update([
                'order_id' => $order->getKey(),
                'status' => ResellerCouponRedemption::STATUS_APPLIED,
                'expires_at' => null,
            ]);
    }

    /** The payment page never opened: give the held use straight back. */
    public function releaseReservationForPayment(StorefrontPayment $payment): void
    {
        if (! $this->tableExists()) {
            return;
        }

        ResellerCouponRedemption::withoutGlobalScopes()
            ->where('storefront_payment_id', $payment->getKey())
            ->where('status', ResellerCouponRedemption::STATUS_RESERVED)
            ->update(['status' => ResellerCouponRedemption::STATUS_RELEASED, 'expires_at' => null]);
    }

    /**
     * A cancelled/returned/refunded order gives its coupon use back, the
     * same way it earns no commission. Idempotent: only an applied
     * redemption is released, once.
     */
    public function releaseForOrder(Order $order): void
    {
        if (! $order->getKey() || ! $this->tableExists()) {
            return;
        }

        ResellerCouponRedemption::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->where('status', ResellerCouponRedemption::STATUS_APPLIED)
            ->update(['status' => ResellerCouponRedemption::STATUS_RELEASED]);
    }
}
