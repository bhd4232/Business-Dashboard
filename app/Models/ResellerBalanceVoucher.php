<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The payment receipt of a zero-condition order paid from the reseller's
 * balance by staff (ResellerOwnCourierService::payFromBalance()). The
 * reseller sees and downloads it in the portal's Vouchers page. A permanent
 * money record, never deleted by users (so no Trash).
 */
class ResellerBalanceVoucher extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'customer_id',
        'order_id',
        'is_cod',
        'voucher_number',
        'product_amount',
        'delivery_charge',
        'from_deposit',
        'from_earnings',
        'deposit_returned',
        'earnings_returned',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_cod' => 'boolean',
            'deposit_returned' => 'decimal:2',
            'product_amount' => 'decimal:2',
            'delivery_charge' => 'decimal:2',
            'from_deposit' => 'decimal:2',
            'from_earnings' => 'decimal:2',
            'earnings_returned' => 'decimal:2',
        ];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** A cash-on-delivery order's store cost still held (not given back yet). */
    public function isOpenCost(): bool
    {
        return $this->is_cod
            && ((float) $this->from_deposit > (float) $this->deposit_returned || (float) $this->from_earnings > (float) $this->earnings_returned);
    }

    /** Everything taken from the reseller's balance for the order. */
    public function totalAmount(): float
    {
        return round((float) $this->from_deposit + (float) $this->from_earnings, 2);
    }

    /** Next voucher number of the company: RV-000001, RV-000002 ... */
    public static function nextNumber(int $companyId): string
    {
        $count = static::withoutGlobalScopes()->where('company_id', $companyId)->count();

        do {
            $number = 'RV-'.str_pad((string) (++$count), 6, '0', STR_PAD_LEFT);
        } while (static::withoutGlobalScopes()->where('company_id', $companyId)->where('voucher_number', $number)->exists());

        return $number;
    }
}
