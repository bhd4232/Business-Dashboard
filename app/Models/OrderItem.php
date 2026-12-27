<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerPricing;
use App\Support\CompanyMedia;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use BelongsToCompany;

    /** resellerSetRate() worked out once per loaded line (false = not yet). */
    protected float|false|null $resellerSetRateMemo = false;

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
        'reseller_team_share',
        'reseller_retail_price',
        'subtotal',
        'discount_amount',
        'is_upsell',
        'serial_numbers',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'returned_quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'reseller_base_price' => 'decimal:2',
        'reseller_team_share' => 'decimal:2',
        'reseller_retail_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'is_upsell' => 'boolean',
        'serial_numbers' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrderItem $item): void {
            $item->company_id ??= $item->order?->company_id;

            // A line added to a store-delivered reseller order after it was placed (staff, in the ERP) keeps the
            // store's rate too, so the reseller's cost and profit cover it (owner request 2026-11-18).
            if ($item->reseller_base_price === null && ($rate = $item->storeRate()) !== null) {
                $item->reseller_base_price = $rate;
                $item->reseller_team_share = $item->teamShare();
            }

            // On a prepaid reseller order the line's own price is what the reseller pays, so a line added in the
            // ERP keeps the team leader's part of it too.
            if ($item->reseller_team_share === null && $item->order?->isResellerPrepaid()) {
                $item->reseller_team_share = $item->teamShare();
            }

            // A line added to a prepaid reseller order outside the portal (staff, in the ERP) keeps the
            // reseller's own rate too, so the customer's invoice never falls back to the store's rate.
            if ($item->reseller_retail_price === null && ($rate = $item->resellerSetRate()) !== null) {
                $item->reseller_retail_price = $rate;
            }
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
        if ($this->reseller_retail_price !== null) {
            return (float) $this->reseller_retail_price;
        }

        return $this->resellerSetRate() ?? (float) $this->unit_price;
    }

    /**
     * What the store charges the reseller for this line's product (the cost frozen on the line), or null when the
     * order is not a store-delivered reseller order or the product has no wholesale rate.
     */
    public function storeRate(): ?float
    {
        $order = $this->order;

        if (! $order?->reseller_customer_id || $order->isResellerPrepaid() || ! $this->product) {
            return null;
        }

        return ResellerPricing::storeRateFor($this->product, $this->productVariant, ResellerBuyingRate::for($order->reseller));
    }

    /**
     * Of what one unit costs the reseller now, their team leader's part; null when there is none. Never more than
     * what the line charges above the company's own price, so a leader is never paid out of the company's part.
     */
    protected function teamShare(): ?float
    {
        $order = $this->order;

        if (! $order?->reseller_customer_id || ! $this->product) {
            return null;
        }

        $rate = ResellerBuyingRate::for($order->reseller);
        $share = ResellerPricing::teamShare($this->product, $this->productVariant, $rate);

        if ($share === null) {
            return null;
        }

        $charged = $order->isResellerPrepaid() ? (float) $this->unit_price : (float) $this->reseller_base_price;

        return max(0.0, min($share, round($charged - (float) ResellerPricing::companyPrice($this->product, $this->productVariant, $rate), 2)));
    }

    /**
     * Owner rule (2026-11-16): the reseller's customer never sees what the
     * store charged the reseller. A line of a prepaid reseller order (zero
     * condition / own courier) that kept no sale rate -- an old order, or a
     * line staff added in the ERP -- is priced at the rate the reseller set
     * for the product in their store (else the suggested selling price),
     * never below the store's rate. Null for any other line.
     */
    public function resellerSetRate(): ?float
    {
        if ($this->resellerSetRateMemo !== false) {
            return $this->resellerSetRateMemo;
        }

        $order = $this->order;
        $rate = null;

        if ($order?->isResellerPrepaid() && $order->reseller_customer_id && $this->product) {
            $reseller = $order->reseller()->withoutGlobalScopes()->first();
            $set = $reseller
                ? app(ResellerOrderPlacementService::class)->defaultPrice($reseller, $this->product, $this->productVariant)
                : null;
            $rate = $set !== null ? round(max($set, (float) $this->unit_price), 2) : null;
        }

        return $this->resellerSetRateMemo = $rate;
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
