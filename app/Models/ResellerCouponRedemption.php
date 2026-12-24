<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a reseller coupon. Reserved while an online payment is in
 * flight (so two checkouts cannot both take the last use), applied once
 * the order exists, and released when the order is cancelled/returned or
 * the payment never completes -- a released use no longer counts against
 * the coupon's usage limit.
 */
class ResellerCouponRedemption extends Model
{
    use BelongsToCompany;

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'company_id',
        'reseller_coupon_id',
        'reseller_customer_id',
        'order_id',
        'storefront_payment_id',
        'amount',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'expires_at' => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(ResellerCoupon::class, 'reseller_coupon_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
