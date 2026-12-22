<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phase 2 coupon: a discount code a reseller makes for their own store.
 * Owner decision (2026-12-22): the discount comes off the reseller's own
 * profit/commission -- ZamZam's base price never changes and ZamZam does
 * not carry the discount. The amount is capped at apply time to the
 * reseller's margin on that order (see ResellerCouponService), so the
 * profit can reach zero but never go below it.
 */
class ResellerCoupon extends Model
{
    use BelongsToCompany;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'company_id',
        'reseller_customer_id',
        'code',
        'type',
        'value',
        'is_active',
        'starts_at',
        'expires_at',
        'usage_limit',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'usage_limit' => 'integer',
        ];
    }

    /** Codes are stored and matched in one shape: trimmed, upper case. */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'reseller_customer_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(ResellerCouponRedemption::class);
    }

    /** Uses that count against the limit right now (applied + live reservations). */
    public function usedCount(): int
    {
        return $this->redemptions()
            ->withoutGlobalScopes()
            ->where(function ($query): void {
                $query->where('status', ResellerCouponRedemption::STATUS_APPLIED)
                    ->orWhere(fn ($q) => $q
                        ->where('status', ResellerCouponRedemption::STATUS_RESERVED)
                        ->where('expires_at', '>', now()));
            })
            ->count();
    }
}
