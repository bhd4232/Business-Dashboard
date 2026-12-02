<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Services\ProductTrashService;
use App\Services\ResellerPricing;
use App\Services\WebsiteWebhookDispatcher;
use App\Support\StorefrontListingCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use BelongsToCompany, HasTranslations, SoftDeletes;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['name', 'description', 'short_description', 'lead_time', 'moq_text', 'meta_title', 'meta_description'];

    /**
     * Set by the website API's PATCH /products/{sku} controller right
     * before saving a change it just made, so the outbound webhook doesn't
     * immediately echo that same change back to the website that sent it —
     * same pattern as Order::$suppressWooCommercePush.
     */
    public bool $suppressWebsiteWebhook = false;

    /**
     * How the Next.js website labels a product's availability. `auto` (the default, and every product that existed
     * before) follows the stock ledger: a product with no stock and no pre-order is not shown. `in_stock`,
     * `incoming`, `on_request` and `out_of_stock` are the owner's own label: the product stays on the website with
     * no stock and the website shows that label (a product sold by quotation, one that is on its way, or one that is
     * sold out but kept listed). `auto_on_request` follows the stock while there is some and shows "On request" when
     * there is none, instead of hiding the product (the old website's "automatic" stock mode, Noor Solar move,
     * step 8). The label never changes stock or what checkout allows.
     */
    public const AVAILABILITY_AUTO = 'auto';

    public const AVAILABILITY_IN_STOCK = 'in_stock';

    public const AVAILABILITY_INCOMING = 'incoming';

    public const AVAILABILITY_ON_REQUEST = 'on_request';

    public const AVAILABILITY_OUT_OF_STOCK = 'out_of_stock';

    public const AVAILABILITY_AUTO_ON_REQUEST = 'auto_on_request';

    public const AVAILABILITY_MODES = [
        self::AVAILABILITY_AUTO => 'Follow the stock',
        self::AVAILABILITY_AUTO_ON_REQUEST => 'Follow the stock, "On request" when empty',
        self::AVAILABILITY_IN_STOCK => 'In stock',
        self::AVAILABILITY_INCOMING => 'Incoming',
        self::AVAILABILITY_ON_REQUEST => 'On request',
        self::AVAILABILITY_OUT_OF_STOCK => 'Out of stock',
    ];

    /** Columns that change what a visitor sees on the website's product page; a change to one tells the website to refresh. */
    public const WEBSITE_LISTING_FIELDS = [
        'availability_mode',
        'show_price',
        'model_number',
        'short_description',
        'lead_time',
        'moq_text',
        'meta_title',
        'meta_description',
        'translations',
    ];

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_COMING_SOON = 'coming_soon';

    public const STATUSES = [
        self::STATUS_AVAILABLE => 'Available',
        self::STATUS_COMING_SOON => 'Coming Soon',
    ];

    public const COMING_SOON_PURCHASE_PRODUCTS = Purchase::CHINA_TO_BD_COST_FIELDS;

    protected $fillable = [
        'company_id',
        'stock_pool_id',
        'supplier_id',
        'name',
        'slug',
        'description',
        'sku',
        'barcode',
        'hs_code',
        'unit',
        'pcs_per_carton',
        'weight_kg',
        'brand',
        'model_number',
        'short_description',
        'lead_time',
        'moq_text',
        'availability_mode',
        'show_price',
        'meta_title',
        'meta_description',
        'supplier_url',
        'awaiting_purchase_id',
        'cost_price',
        'sale_price',
        'reseller_wholesale_rate',
        'reseller_suggested_price',
        'price',
        'stock',
        'reorder_level',
        'moq',
        'tier_prices',
        'vat_rate',
        'is_active',
        'status',
        'is_preorder',
        'preorder_advance_percent',
        'image',
        'gallery_images',
        'variant_attributes',
        'has_variants',
        'category_id',
        'trash_reason',
        'trash_note',
        'translations',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'reseller_wholesale_rate' => 'decimal:2',
        'reseller_suggested_price' => 'decimal:2',
        'price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'weight_kg' => 'decimal:3',
        'is_active' => 'boolean',
        'moq' => 'integer',
        'tier_prices' => 'array',
        'is_preorder' => 'boolean',
        'preorder_advance_percent' => 'integer',
        'awaiting_purchase_id' => 'integer',
        'gallery_images' => 'array',
        'variant_attributes' => 'array',
        'has_variants' => 'boolean',
        'show_price' => 'boolean',
        'trash_cascade' => 'array',
        'translations' => 'json:unicode',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if (filled($product->slug)) {
                $product->slug = Str::slug($product->slug);

                return;
            }

            $product->slug = static::uniqueSlug($product);
        });

        static::saved(function (Product $product): void {
            StorefrontListingCache::forgetCompany($product->company_id);

            // Stock is deliberately excluded here: it only ever changes via
            // a StockMovement (StockMovementService::syncProductStock()
            // writes the derived total through a query-builder mass update,
            // which never fires this hook anyway) — StockMovement::booted()
            // is the single dispatch point for stock-driven webhooks.
            if (! $product->suppressWebsiteWebhook && $product->wasChanged(['price', 'sale_price', ...self::WEBSITE_LISTING_FIELDS])) {
                app(WebsiteWebhookDispatcher::class)->dispatchProductUpdated($product);
            }
        });

        // Trash (plan T5b): the rules and what goes to Trash together with the product
        // live in ProductTrashService, so a delete from any screen, the API or a job behaves the same.
        static::deleting(function (Product $product): void {
            if (! $product->isForceDeleting()) {
                app(ProductTrashService::class)->moveToTrash($product);
            }
        });
        static::deleted(function (Product $product): void {
            StorefrontListingCache::forgetCompany($product->company_id);

            if (! $product->isForceDeleting()) {
                app(WebsiteWebhookDispatcher::class)->dispatchProductRemoved($product);
            }
        });
        static::restored(function (Product $product): void {
            app(ProductTrashService::class)->restoreFromTrash($product);
            StorefrontListingCache::forgetCompany($product->company_id);
            app(WebsiteWebhookDispatcher::class)->dispatchProductUpdated($product);
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function videos()
    {
        return $this->hasMany(ProductVideo::class)->orderBy('sort_order')->orderBy('id');
    }

    public function reviews()
    {
        return $this->hasMany(ProductReview::class);
    }

    /** The specification table shown on the website's product page, in the admin's order. */
    public function specs()
    {
        return $this->hasMany(ProductSpec::class)->orderBy('sort_order')->orderBy('id');
    }

    /** The datasheet, manual, warranty and other files a visitor can download, in the admin's order. */
    public function documents()
    {
        return $this->hasMany(ProductDocument::class)->orderBy('sort_order')->orderBy('id');
    }

    /** The owner labelled the availability by hand (in stock / incoming / on request / out of stock) instead of following the stock. */
    public function hasManualAvailability(): bool
    {
        return in_array($this->availability_mode, [
            self::AVAILABILITY_IN_STOCK,
            self::AVAILABILITY_INCOMING,
            self::AVAILABILITY_ON_REQUEST,
            self::AVAILABILITY_OUT_OF_STOCK,
        ], true);
    }

    /**
     * The label the website API sends as `availability`: the owner's own label, or null while the product follows the
     * stock (then `stock_status` is the answer). In "follow the stock, On request when empty" mode it is null while
     * there is stock or a pre-order, and "on_request" otherwise, so the product stays listed instead of being hidden.
     */
    public function effectiveAvailability(): ?string
    {
        if ($this->hasManualAvailability()) {
            return $this->availability_mode;
        }

        if ($this->availability_mode === self::AVAILABILITY_AUTO_ON_REQUEST) {
            return (int) $this->stock > 0 || $this->is_preorder ? null : self::AVAILABILITY_ON_REQUEST;
        }

        return null;
    }

    /** False when the owner turned "Show the price on the website" off: no price is sent and the product is quotation-only. */
    public function showsPriceOnWebsite(): bool
    {
        return (bool) ($this->show_price ?? true);
    }

    /**
     * Products the Next.js website lists: those a visitor can buy now (see scopeAvailableToBuy) plus those the owner
     * labelled by hand, which stay listed with no stock. The Blade storefront and the resellers keep scopeAvailableToBuy.
     */
    public function scopeListedOnWebsite(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where('products.availability_mode', '!=', self::AVAILABILITY_AUTO)
            ->orWhere(fn (Builder $buyable) => $buyable->availableToBuy()));
    }

    /**
     * Products a visitor can buy right now: in stock, or open for pre-order. The storefront and the reseller views use
     * this so a sold-out product stays hidden (owner request 2026-11-05); it comes back on its own once stock is added.
     */
    public function scopeAvailableToBuy(Builder $query): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where('products.stock', '>', 0)
            ->orWhere('products.is_preorder', true));
    }

    public function activeVariants()
    {
        return $this->variants()->where('is_active', true);
    }

    /**
     * Every photo of the product: the main image, the gallery and the images
     * of its active variants, without repeats. Used by the reseller portal's
     * product details and its "Download photos" zip.
     *
     * @return list<string>
     */
    public function allImagePaths(): array
    {
        return collect([$this->image, ...($this->gallery_images ?? [])])
            ->merge($this->variants->where('is_active', true)->flatMap(fn (ProductVariant $variant): array => $variant->images ?? []))
            ->filter(fn ($path): bool => is_string($path) && $path !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockPool(): BelongsTo
    {
        return $this->belongsTo(StockPool::class);
    }

    /** The supplier this product is mainly bought from (drives the supplier account). */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** True when this product is the pool member whose ledger holds the real stock (see StockPool). */
    public function isPoolSource(): bool
    {
        return $this->stock_pool_id !== null
            && (int) $this->stockPool?->source_product_id === (int) $this->getKey();
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function getSellingPriceAttribute(): float
    {
        // A storefront visitor shopping through a reseller sees that
        // reseller's price for their catalog products (see ResellerPricing);
        // everywhere else — admin, reports, jobs — this is never active.
        return app(ResellerPricing::class)->priceFor($this) ?? $this->baseSellingPrice();
    }

    /** The product's own selling price, ignoring any reseller price. */
    public function baseSellingPrice(): float
    {
        return (float) ($this->sale_price ?? $this->price ?? 0);
    }

    /**
     * The selling (market) price the admin suggests to resellers for this
     * product: what a reseller's customers pay unless the reseller sets their
     * own price. Falls back to the product's own selling price when the admin
     * set none.
     */
    public function resellerSuggestedPrice(): float
    {
        $price = (float) ($this->reseller_suggested_price ?? 0);

        return $price > 0 ? round($price, 2) : $this->baseSellingPrice();
    }

    /**
     * A reseller's wholesale buying rate: the rate the admin set for resellers,
     * else the lowest wholesale tier price. Null when neither is set or the
     * product has variants (variant lines keep their own rate, so they aren't
     * reseller-priced at product level).
     */
    public function resellerWholesaleRate(): ?float
    {
        if ($this->has_variants) {
            return null;
        }

        $explicit = (float) ($this->reseller_wholesale_rate ?? 0);

        if ($explicit > 0) {
            return round($explicit, 2);
        }

        $tiers = $this->rawNormalizedTiers();

        return $tiers === [] ? null : (float) min(array_column($tiers, 'price'));
    }

    /**
     * Percentage of the line subtotal payable online in advance when this
     * product is fulfilled as a pre-order. Defaults to full payment.
     */
    public function preorderAdvancePercent(): int
    {
        $percent = (int) ($this->preorder_advance_percent ?? 100);

        return min(100, max(1, $percent));
    }

    /**
     * Minimum order quantity for the storefront. Products without an
     * explicit MOQ behave as before (minimum 1).
     */
    public function effectiveMoq(): int
    {
        // A reseller's store sells to the reseller's own retail customers, so the wholesale minimum does not apply
        // there (owner decision 2026-11-07). The portal and the main store are not in a reseller context and keep it.
        if (app(ResellerPricing::class)->reseller() !== null) {
            return 1;
        }

        return max(1, (int) ($this->moq ?? 1));
    }

    /**
     * Wholesale tiers as a validated, min_qty-ascending list of
     * ['min_qty' => int, 'price' => float] rows. Invalid rows are dropped.
     */
    public function normalizedTiers(): array
    {
        // Hidden while a reseller price applies: the lowest tier is the
        // reseller's own buying rate, not something their customers see.
        if (app(ResellerPricing::class)->priceFor($this) !== null) {
            return [];
        }

        return $this->rawNormalizedTiers();
    }

    protected function rawNormalizedTiers(): array
    {
        return collect($this->tier_prices ?? [])
            ->map(fn ($tier): ?array => is_array($tier) && (int) ($tier['min_qty'] ?? 0) > 0 && is_numeric($tier['price'] ?? null)
                ? ['min_qty' => (int) $tier['min_qty'], 'price' => (float) $tier['price']]
                : null)
            ->filter()
            ->sortBy('min_qty')
            ->values()
            ->all();
    }

    /**
     * Unit price for a given quantity: the deepest matching wholesale tier,
     * falling back to the regular selling price. Tier prices apply to the
     * base product price only; variant lines keep their own variant price.
     */
    public function priceForQuantity(int $quantity): float
    {
        $price = $this->selling_price;

        foreach ($this->normalizedTiers() as $tier) {
            if ($quantity >= $tier['min_qty']) {
                $price = $tier['price'];
            }
        }

        return $price;
    }

    public static function ensureComingSoonPurchaseProducts(): void
    {
        foreach (self::COMING_SOON_PURCHASE_PRODUCTS as $name) {
            $product = self::query()->firstOrNew(['name' => $name]);

            $product->fill([
                'sku' => $product->sku ?: self::comingSoonSku($name),
                'price' => $product->price ?? 0,
                'sale_price' => $product->sale_price ?? 0,
                'cost_price' => $product->cost_price ?? 0,
                'stock' => $product->stock ?? 0,
                'unit' => $product->unit ?: 'pcs',
                'reorder_level' => $product->reorder_level ?? 0,
                'vat_rate' => $product->vat_rate ?? 0,
                'is_active' => false,
                'status' => self::STATUS_COMING_SOON,
            ]);

            $product->save();
        }
    }

    protected static function comingSoonSku(string $name): string
    {
        $baseSku = 'CS-'.Str::upper(Str::slug($name));
        $sku = $baseSku;
        $suffix = 2;

        while (self::query()->where('sku', $sku)->exists()) {
            $sku = "{$baseSku}-{$suffix}";
            $suffix++;
        }

        return $sku;
    }

    protected static function uniqueSlug(Product $product): string
    {
        $base = Str::slug($product->name) ?: Str::slug($product->sku) ?: 'product';
        $slug = $base;
        $suffix = 2;

        while (static::query()
            ->withTrashed()
            ->when($product->company_id, fn ($query) => $query->where('company_id', $product->company_id))
            ->where('slug', $slug)
            ->when($product->exists, fn ($query) => $query->whereKeyNot($product->getKey()))
            ->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /**
     * $referenceType/$referenceId/$reason/$note let a caller other than the
     * admin product form (currently: the website API's stock-sync endpoint,
     * see App\Http\Controllers\Api\V1\ProductController) stamp the resulting
     * StockMovement with its own origin instead of `self::class` — this is
     * how StockMovement::booted()'s webhook dispatch trigger tells an
     * API-originated adjustment apart from an admin-made one.
     */
    public function setStockFromProductForm(
        int $targetStock,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $reason = null,
        ?string $note = null,
        ?int $warehouseId = null,
    ): void {
        $this->refresh();

        $currentStock = (int) $this->stock;

        if ($targetStock === $currentStock) {
            return;
        }

        $warehouseId ??= Warehouse::defaultIdForCompany((int) $this->company_id);

        if ($currentStock === 0 && $targetStock > 0 && ! $this->stockMovements()->exists()) {
            StockMovement::query()->create([
                'product_id' => $this->getKey(),
                'warehouse_id' => $warehouseId,
                'type' => 'opening',
                'quantity' => $targetStock,
                'reference_type' => $referenceType ?? self::class,
                'reference_id' => $referenceId ?? $this->getKey(),
                'reason' => $reason ?? 'Opening stock setup',
                'note' => $note ?? 'Opening stock from product form',
            ]);

            return;
        }

        StockMovement::query()->create([
            'product_id' => $this->getKey(),
            'warehouse_id' => $warehouseId,
            'type' => 'adjustment',
            'quantity' => $targetStock - $currentStock,
            'reference_type' => $referenceType ?? self::class,
            'reference_id' => $referenceId ?? $this->getKey(),
            'reason' => $reason ?? 'Product form stock correction',
            'note' => $note ?? 'Stock adjustment from product form',
        ]);
    }

    public function isLowStock(): bool
    {
        return $this->stock <= $this->reorder_level;
    }
}
