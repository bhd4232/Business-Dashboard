<?php

namespace App\Models;

use App\Services\ResellerNotificationService;
use App\Models\Concerns\BelongsToCompany;
use App\Services\ResellerPricing;
use App\Support\Locale\TranslatedText;
use App\Support\ResellerBuyingRate;
use App\Support\StorefrontListingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'product_id',
        'sku',
        'options',
        'translations',
        'cost_price',
        'sale_price',
        'reseller_wholesale_rate',
        'reseller_suggested_price',
        'stock',
        'weight_kg',
        'images',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'options' => 'array',
        'translations' => 'array',
        'images' => 'array',
        'cost_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'reseller_wholesale_rate' => 'decimal:2',
        'reseller_suggested_price' => 'decimal:2',
        'weight_kg' => 'decimal:3',
        'stock' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Set while a stock movement is already changing both the variation's
     * total and its warehouse shelf, so the saved hook must not apply the
     * change a second time.
     */
    public bool $skipWarehouseReconciliation = false;

    protected static function booted(): void
    {
        static::creating(function (ProductVariant $variant): void {
            if (! $variant->company_id && $variant->product_id) {
                $variant->company_id = Product::withoutGlobalScopes()
                    ->whereKey($variant->product_id)
                    ->value('company_id');
            }
        });

        // A reseller who sells the product hears when what they pay for a variation changes.
        static::updated(function (ProductVariant $variant): void {
            if ($variant->wasChanged(['reseller_wholesale_rate', 'sale_price'])
                && $variant->product
                && (new static)->setRawAttributes($variant->getRawOriginal())->setRelation('product', $variant->product)->resellerRate() !== $variant->resellerRate()) {
                app(ResellerNotificationService::class)->priceChanged($variant->product);
            }
        });

        // Keep parent product stock in sync with the sum of variant stock.
        static::saved(function (ProductVariant $variant): void {
            $variant->syncProductStock();
            $variant->syncDefaultWarehouseStock();
        });

        static::deleted(function (ProductVariant $variant): void {
            ProductVariantWarehouseStock::withoutGlobalScopes()
                ->where('product_variant_id', $variant->getKey())
                ->delete();

            $variant->syncProductStock();
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(ProductVariantWarehouseStock::class, 'product_variant_id');
    }

    /**
     * Human label from options, e.g. "Size: M / Color: Red".
     */
    public function label(): string
    {
        return collect($this->options ?? [])
            ->map(fn ($value, $key) => $key.': '.$value)
            ->implode(' / ');
    }

    /**
     * The name the website shows: the Bangla name typed for the variation (`translations.label.bn`) when the visitor
     * reads Bangla, else the name built from the options (label()).
     */
    public function websiteLabel(?string $locale = null): string
    {
        return TranslatedText::of(['label' => $this->label(), 'translations' => $this->translations ?? []], 'label', $locale) ?? '';
    }

    /**
     * Effective sale price — falls back to the parent product's price. A
     * storefront visitor shopping through a reseller sees that reseller's
     * price for the variations they sell (see ResellerPricing); everywhere
     * else — admin, reports, jobs — that is never active.
     */
    public function effectiveSalePrice(): float
    {
        return app(ResellerPricing::class)->variantPriceFor($this) ?? $this->baseSalePrice();
    }

    /** The variation's own sale price, ignoring any reseller price. */
    public function baseSalePrice(): float
    {
        return (float) ($this->sale_price ?? $this->product?->sale_price ?? 0);
    }

    /**
     * The company's wholesale rate of this variation for resellers: its explicit reseller wholesale rate when one
     * is set, else its own sale price. Null when neither is set.
     */
    public function resellerRate(): ?float
    {
        $explicit = (float) ($this->reseller_wholesale_rate ?? 0);
        $rate = $explicit > 0 ? $explicit : $this->baseSalePrice();

        return $rate > 0 ? round($rate, 2) : null;
    }

    /**
     * What a reseller pays for this variation: its wholesale rate plus the company's reseller cost per unit and,
     * in a leader's team, the leader's share (the same rule as a product's). Null when it has no rate.
     */
    public function resellerCost(ResellerBuyingRate $rate): ?float
    {
        $wholesale = $this->resellerRate();

        return $wholesale === null ? null : $rate->price(round($wholesale + max(0, $rate->costPerUnit), 2));
    }

    /**
     * The selling (market) price the admin suggests to resellers for this
     * variation (owner decision 2026-10-14): what their customers pay unless
     * the reseller sets their own price. Null when the admin set none -- the
     * reseller must then set a price before it can be sold; it is never sold
     * at the wholesale rate.
     */
    public function resellerSuggestedPrice(): ?float
    {
        $price = (float) ($this->reseller_suggested_price ?? 0);

        return $price > 0 ? round($price, 2) : null;
    }

    /**
     * Effective cost price — falls back to the parent product's cost price.
     */
    public function effectiveCostPrice(): float
    {
        return (float) ($this->cost_price ?? $this->product?->cost_price ?? 0);
    }

    /**
     * Effective weight in kg — falls back to the parent product's weight.
     * Null when neither has a weight.
     */
    public function effectiveWeightKg(): ?float
    {
        $weight = $this->weight_kg ?? $this->product?->weight_kg;

        return $weight !== null ? (float) $weight : null;
    }

    public function syncProductStock(): void
    {
        $product = $this->product()->withoutGlobalScopes()->first();

        if (! $product || ! $product->has_variants) {
            return;
        }

        $stock = (int) ProductVariant::withoutGlobalScopes()
            ->where('product_id', $product->getKey())
            ->where('is_active', true)
            ->sum('stock');

        $product->newQueryWithoutScopes()
            ->whereKey($product->getKey())
            ->update(['stock' => $stock]);

        StorefrontListingCache::forgetCompanyIfAvailabilityChanged($product->company_id, (int) $product->stock, $stock);
    }

    /**
     * A variation's stock typed directly on the product form lands in the
     * company's default warehouse; stock movements book their own warehouse.
     * The shelf split always follows the variation's total this way.
     */
    public function syncDefaultWarehouseStock(): void
    {
        if ($this->skipWarehouseReconciliation || $this->getAttribute('stock') === null) {
            return;
        }

        if (! $this->wasRecentlyCreated && ! $this->wasChanged('stock')) {
            return;
        }

        $delta = $this->wasRecentlyCreated
            ? (int) $this->stock
            : (int) $this->stock - (int) $this->getOriginal('stock');

        if ($delta === 0) {
            return;
        }

        $warehouseId = Warehouse::defaultIdForCompany((int) $this->company_id);

        if ($warehouseId) {
            ProductVariantWarehouseStock::adjust($this, $warehouseId, $delta);
        }
    }
}
