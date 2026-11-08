<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\ResellerCommissionService;
use App\Support\CompanyMedia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'order_id',
        'product_id',
        'product_variant_id',
        'variant_label',
        'quantity',
        'returned_quantity',
        'unit_price',
        'unit_cost',
        'reseller_base_price',
        'reseller_retail_price',
        'subtotal',
        'discount_amount',
        'is_upsell',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'returned_quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'reseller_base_price' => 'decimal:2',
        'reseller_retail_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'is_upsell' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrderItem $item): void {
            $item->company_id ??= $item->order?->company_id;
        });

        static::saving(function (OrderItem $item): void {
            if ($item->unit_cost === null) {
                $item->unit_cost = $item->product?->cost_price ?? 0;
            }

            $item->subtotal = (int) $item->quantity * (float) $item->unit_price;
        });

        static::saved(function (OrderItem $item): void {
            $item->order?->syncTotalsStockAndCustomerBalance();

            if ($item->order) {
                app(ResellerCommissionService::class)->sync($item->order);
            }
        });

        static::deleted(function (OrderItem $item): void {
            $item->order?->syncTotalsStockAndCustomerBalance();

            if ($item->order) {
                app(ResellerCommissionService::class)->sync($item->order);
            }
        });
    }

    /**
     * The unit price the buyer may see: on a reseller's own-courier order
     * that is the reseller's retail price, never the store's price.
     */
    public function buyerUnitPrice(): float
    {
        return (float) ($this->reseller_retail_price ?? $this->unit_price);
    }

    public function buyerSubtotal(): float
    {
        return round($this->buyerUnitPrice() * (int) $this->quantity, 2);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Photo to show next to this line on the order page: the chosen variation's first image, else the product's main
     * image (owner request 2026-11-06). Null when neither has one, so the page draws a plain placeholder.
     */
    public function imageUrl(): ?string
    {
        $path = collect($this->productVariant?->images ?? [])
            ->first(fn ($image): bool => is_string($image) && $image !== '')
            ?: $this->product?->image;

        return filled($path) ? CompanyMedia::filamentPublicUrl($path, $this->product) : null;
    }

    /**
     * Weight of one unit in kg: the chosen variation's weight, else the
     * product's. Null when neither has one.
     */
    public function unitWeightKg(): ?float
    {
        $weight = $this->productVariant?->weight_kg ?? $this->product?->weight_kg;

        return $weight !== null ? (float) $weight : null;
    }
}
