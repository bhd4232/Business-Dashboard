<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\OrderSampleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A sample a wholesale customer took (or was sent) together with an order (owner request 2026-11-28): a customer who
 * confirms an order from the office or by phone, pays an advance and wants to see a sample first. It lives under the
 * order, with what was given, the day, how it was handed over and who took it.
 *
 * It is a record only: it moves no stock and no money. A record deleted by mistake goes to the order's Trash.
 */
class OrderSample extends Model
{
    use BelongsToCompany, SoftDeletes;

    public const HANDED_OVER_OFFICE = 'office';

    public const HANDED_OVER_SENT = 'sent';

    public const HANDED_OVER_OTHER = 'other';

    public const HANDED_OVER = [
        self::HANDED_OVER_OFFICE => 'Taken from the office',
        self::HANDED_OVER_SENT => 'Sent to the customer',
        self::HANDED_OVER_OTHER => 'Other',
    ];

    public const PAID_BY_NONE = 'none';

    public const PAID_BY_CUSTOMER = 'customer';

    public const PAID_BY_SHOP = 'shop';

    public const PAID_BY = [
        self::PAID_BY_NONE => 'No delivery charge',
        self::PAID_BY_CUSTOMER => 'The customer paid the delivery charge',
        self::PAID_BY_SHOP => 'We paid the delivery charge',
    ];

    protected $fillable = [
        'company_id', 'order_id', 'given_on', 'handed_over', 'taken_by', 'courier_name', 'tracking_id', 'tracking_link',
        'charge_paid_by', 'delivery_charge', 'goods_cost', 'delivery_cost_id', 'goods_cost_id', 'items', 'note', 'recorded_by',
    ];

    protected $casts = [
        'given_on' => 'date',
        'items' => 'array',
        'delivery_charge' => 'decimal:2',
        'goods_cost' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrderSample $sample): void {
            $sample->company_id ??= $sample->order?->company_id;
            $sample->recorded_by ??= auth()->id();
        });

        // Moving a record to Trash gives its stock and costs back; restoring it takes them again (the restore is refused
        // when the stock is no longer there). A permanent delete only removes the row: the trash already gave them back.
        static::deleted(function (OrderSample $sample): void {
            if (! $sample->isForceDeleting()) {
                app(OrderSampleService::class)->revokeEffects($sample);
            }
        });

        static::restoring(function (OrderSample $sample): void {
            app(OrderSampleService::class)->assertStockFor($sample->order, $sample->items ?? []);
        });

        static::restored(function (OrderSample $sample): void {
            app(OrderSampleService::class)->applyEffects($sample->order, $sample, auth()->user());
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The lines of the form as they are kept: the name of a product picked from the list is written down (so the record
     * reads right later), a line with neither product nor name is dropped, the quantity is at least one.
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @return array<int, array{product_id: int|null, name: string, quantity: int}>
     */
    public static function normalizeItems(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $productId = filled($line['product_id'] ?? null) ? (int) $line['product_id'] : null;
            $name = trim((string) ($line['name'] ?? ''));

            if ($productId !== null && $name === '') {
                $name = (string) Product::query()->whereKey($productId)->value('name');
            }

            if ($name === '') {
                continue;
            }

            $items[] = [
                'product_id' => $productId,
                'name' => $name,
                'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
            ];
        }

        return $items;
    }

    /** Whether it went by courier (the courier, tracking and charge fields apply). */
    public function wasSent(): bool
    {
        return $this->handed_over === self::HANDED_OVER_SENT;
    }

    /** "Phone Stand × 2, Charger × 1": what was given, one short line. */
    public function itemsText(): string
    {
        return collect($this->items ?? [])
            ->map(fn (array $line): string => trim(($line['name'] ?? '').' × '.(int) ($line['quantity'] ?? 1)))
            ->filter(fn (string $text): bool => $text !== '× 1' && $text !== '')
            ->implode(', ');
    }
}
