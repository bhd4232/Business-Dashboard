<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * A manually recorded cost line against an order — courier delivery cost,
 * COD charge, product purchase cost, or a catch-all "other" cost — kept as
 * an itemized, notatable, editable ledger (rather than a single settings-
 * driven number) so staff can log real per-order costs the way they
 * actually happen. Feeds the "Profit" figure on OrderInfolist's Totals
 * section: total_amount - OrderItem COGS - sum(OrderCost.amount).
 */
class OrderCost extends Model
{
    use BelongsToCompany;

    public const HEAD_PURCHASE = 'purchase';

    public const HEAD_COURIER_DELIVERY = 'courier_delivery';

    public const HEAD_COD = 'cod';

    public const HEAD_OTHER = 'other';

    /** The rider fee the shop paid for an instant delivery (Pathao Parcel, Lalamove, Uber Parcel...). */
    public const HEAD_INSTANT_DELIVERY = 'instant_delivery';

    /** The delivery charge the shop paid to send something extra to the customer (OrderExtraShipment). */
    public const HEAD_EXTRA_SHIPMENT = 'extra_shipment';

    /** The delivery charge the shop paid to send a sample to the customer (OrderSample). */
    public const HEAD_SAMPLE_DELIVERY = 'sample_delivery';

    /** What the products of a sample cost (OrderSample): they left stock for the customer, so they are a cost of the order. */
    public const HEAD_SAMPLE_GOODS = 'sample_goods';

    public const HEADS = [
        self::HEAD_SAMPLE_DELIVERY => 'Sample Delivery Cost',
        self::HEAD_SAMPLE_GOODS => 'Sample Product Cost',
        self::HEAD_EXTRA_SHIPMENT => 'Extra Shipment Delivery Cost',
        self::HEAD_PURCHASE => 'Purchase Cost',
        self::HEAD_COURIER_DELIVERY => 'Courier Delivery Cost',
        self::HEAD_COD => 'COD Cost',
        self::HEAD_INSTANT_DELIVERY => 'Instant Delivery Cost',
        self::HEAD_OTHER => 'Other Cost',
    ];

    protected $fillable = [
        'company_id',
        'order_id',
        'courier_booking_id',
        'cost_head',
        'amount',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrderCost $cost): void {
            $cost->company_id ??= $cost->order?->company_id;
            $cost->cost_head ??= self::HEAD_OTHER;
        });

        // Staff typing (or removing) a courier delivery / COD cost by hand decides whether the automatic one from the
        // courier booking counts: never both (CourierCostService).
        $resyncCourierCosts = function (OrderCost $cost): void {
            if ($cost->courier_booking_id !== null
                || ! in_array($cost->cost_head, [self::HEAD_COURIER_DELIVERY, self::HEAD_COD], true)) {
                return;
            }

            CourierBooking::withoutGlobalScopes()
                ->where('order_id', $cost->order_id)
                ->get()
                ->each(fn (CourierBooking $booking) => app(\App\Services\CourierCostService::class)->sync($booking));
        };
        static::saved($resyncCourierCosts);
        static::deleted($resyncCourierCosts);

        static::saving(function (OrderCost $cost): void {
            if ((float) $cost->amount < 0) {
                throw ValidationException::withMessages([
                    'amount' => __('Cost amount cannot be negative.'),
                ]);
            }
        });
    }

    /** The courier booking this cost is kept up to date from (CourierCostService); null for a cost typed by staff. */
    public function courierBooking(): BelongsTo
    {
        return $this->belongsTo(CourierBooking::class);
    }

    /** A cost the system keeps from a courier booking: staff do not edit or delete it by hand. */
    public function isFromCourierBooking(): bool
    {
        return $this->courier_booking_id !== null;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
