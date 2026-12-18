<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement of a customer's credit (CustomerCreditService): + money paid above an order's total, - credit used to
 * pay an order. The credit is the sum of the rows. The rows are written by the system from the Payments History, never
 * typed or deleted by hand, so the credit always matches the payments.
 */
class CustomerCreditEntry extends Model
{
    use BelongsToCompany;

    public const TYPE_OVERPAYMENT = 'overpayment';

    public const TYPE_USED = 'used';

    public const TYPES = [
        self::TYPE_OVERPAYMENT => 'Paid above the order total',
        self::TYPE_USED => 'Used to pay an order',
    ];

    protected $fillable = [
        'company_id',
        'customer_id',
        'order_id',
        'order_payment_id',
        'type',
        'amount',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }
}
