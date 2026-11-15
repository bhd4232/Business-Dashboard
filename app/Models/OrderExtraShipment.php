<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something sent to the customer after the order (owner request 2026-11-15): a missing item, a bag, a gift. It lives
 * under its order, with what was sent, who paid the delivery charge, the courier and photo / video proof.
 * Never deleted: it may have moved stock, an order cost or the reseller's deposit.
 */
class OrderExtraShipment extends Model
{
    use BelongsToCompany;

    public const REASON_MISSING_ITEM = 'missing_item';

    public const REASON_ACCESSORY = 'accessory';

    public const REASON_GIFT = 'gift';

    public const REASON_OTHER = 'other';

    public const REASONS = [
        self::REASON_MISSING_ITEM => 'Item the customer did not get',
        self::REASON_ACCESSORY => 'Bag or accessory that goes with the product',
        self::REASON_GIFT => 'Gift',
        self::REASON_OTHER => 'Other',
    ];

    public const PAID_BY_CUSTOMER = 'customer';

    public const PAID_BY_SHOP = 'shop';

    public const PAID_BY_RESELLER = 'reseller';

    public const PAID_BY_NONE = 'none';

    public const PAID_BY = [
        self::PAID_BY_CUSTOMER => 'The customer paid the delivery charge',
        self::PAID_BY_SHOP => 'We paid the delivery charge',
        self::PAID_BY_RESELLER => 'The reseller paid the delivery charge',
        self::PAID_BY_NONE => 'No delivery charge',
    ];

    protected $fillable = [
        'company_id', 'order_id', 'reason', 'charge_paid_by', 'delivery_charge', 'courier_name', 'tracking_id',
        'tracking_link', 'sent_on', 'note', 'proofs', 'reseller_charged', 'order_cost_id', 'reseller_deposit_entry_id', 'recorded_by',
        'recorded_by_customer_id',
    ];

    protected $casts = [
        'delivery_charge' => 'decimal:2',
        'reseller_charged' => 'decimal:2',
        'sent_on' => 'date',
        'proofs' => 'array',
    ];

    /** Open until the order is delivered (owner rule 2026-11-15): after that the record is fixed. */
    public function isEditable(): bool
    {
        $order = $this->order;

        return $order !== null && ! in_array($order->workflowStage(), [
            Order::STAGE_DELIVERED, Order::STAGE_COMPLETED, Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED,
        ], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderExtraShipmentItem::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The proof files with a viewable address.
     *
     * @return array<int, array{url: string, type: string}>
     */
    public function proofFiles(): array
    {
        return collect($this->proofs ?? [])
            ->map(fn (array $proof): array => [
                'url' => (string) \App\Support\CompanyMedia::filamentPublicUrl($proof['path'] ?? null, null, $this->company_id),
                'type' => $proof['type'] ?? 'image',
            ])
            ->filter(fn (array $proof): bool => $proof['url'] !== '')
            ->values()
            ->all();
    }

    /** "2 × Bag, 1 × Charger" */
    public function itemsText(): string
    {
        return $this->items->map(fn (OrderExtraShipmentItem $item): string => $item->quantity.' × '.$item->name)->implode(', ');
    }
}
