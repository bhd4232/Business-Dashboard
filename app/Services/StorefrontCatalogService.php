<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductReview;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\StorefrontSetting;
use App\Support\StorefrontApi\Media;
use App\Support\StorefrontApi\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read-only catalog shapes for the headless Next.js storefront
 * (/api/v1/storefront/*). Visibility rules deliberately mirror the Blade
 * storefront (ProductIndexController / ProductShowController): a product is
 * shown only while it is active and "available" — and every query runs under
 * CompanyContext, which ResolveCompanyFromApiKey has already set.
 *
 * Prices are plain ERP data: `price` is the regular price, `sale_price` the
 * discounted one. A collection's optional `deal_price` is reported separately
 * (`deal`) while that collection is live; nothing here changes what checkout
 * charges — that is decided server-side at checkout, never by the website.
 */
class StorefrontCatalogService
{
    /** URL slug => Offer collection kind. */
    public const KIND_SLUGS = [
        'flash-sale' => Offer::KIND_FLASH_SALE,
        'trending' => Offer::KIND_TRENDING,
        'new-arrivals' => Offer::KIND_NEW_ARRIVALS,
    ];

    /** How many specification rows a product card carries (the first ones in the admin's order). */
    public const CARD_SPEC_COUNT = 2;

    /** @var array<int, array<string, mixed>>|null product_id => live deal */
    protected ?array $deals = null;

    /** @var Collection<int, Offer>|null */
    protected ?Collection $live = null;

    /** @var array<int, array<string, string>>|null product_id => the live collection kinds it is in */
    protected ?array $kinds = null;

    /** The site's "Show sold-out products as On request" setting, read once. */
    protected ?bool $soldOutOnRequest = null;

    public function __construct(protected Company $company) {}

    /**
     * True when the company's Next.js site keeps a product that follows the stock listed, labelled "On request", once
     * its stock runs out (the Noor Solar website's rule). Off: a sold-out product is hidden (owner request 2026-11-05).
     */
    public function soldOutOnRequest(): bool
    {
        return $this->soldOutOnRequest ??= (bool) StorefrontSetting::nextjsFor((int) $this->company->getKey())?->stock_out_on_request;
    }

    /** The availability label the website shows: the owner's own label, "on_request" for a sold-out product when the site keeps those, or null. */
    protected function availabilityFor(Product $product, int $stock, bool $isPreorder): ?string
    {
        if ($product->hasManualAvailability()) {
            return $product->availability_mode;
        }

        return $stock <= 0 && ! $isPreorder && $this->soldOutOnRequest() ? Product::AVAILABILITY_ON_REQUEST : null;
    }

    public static function kindSlug(?string $kind): ?string
    {
        $slug = array_search($kind, self::KIND_SLUGS, true);

        return $slug === false ? null : $slug;
    }

    /** Products the storefront may show, with the rating aggregates a card needs. */
    public function visibleProducts(): Builder
    {
        return Product::query()
            ->with(['category', 'specs'])
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->listedOnWebsite($this->soldOutOnRequest())
            ->withCount(['reviews as approved_reviews_count' => fn (Builder $query) => $query->approved()])
            ->withAvg(['reviews as approved_reviews_avg' => fn (Builder $query) => $query->approved()], 'rating');
    }

    /** @return array<string, mixed> */
    public function card(Product $product): array
    {
        $price = (float) $product->price;
        $salePrice = $product->sale_price !== null ? (float) $product->sale_price : null;
        $hasDiscount = $salePrice !== null && $price > 0 && $salePrice < $price;
        $stock = (int) $product->stock;
        $isPreorder = (bool) $product->is_preorder;
        // "Show the price on the website" off: no price of any kind leaves the ERP and the product is quotation-only.
        $priceVisible = $product->showsPriceOnWebsite();
        // Normally loaded together with the list (visibleProducts); a card built from a single model loads them here.
        $product->loadMissing('specs');

        return [
            'id' => $product->getKey(),
            'sku' => $product->sku,
            'slug' => $product->slug,
            'name' => $product->translated('name'),
            'brand' => $product->brand,
            'model' => $product->model_number,
            'short_description' => $product->translated('short_description'),
            'unit' => $product->unit,
            'category' => $product->category ? [
                'id' => $product->category->getKey(),
                'name' => $product->category->translated('name'),
                'slug' => $product->category->slug,
            ] : null,
            'image_url' => Media::url($product->image, $this->company),
            'price_visible' => $priceVisible,
            'price' => $priceVisible ? $price : null,
            'sale_price' => $priceVisible ? $salePrice : null,
            'selling_price' => $priceVisible ? ($salePrice ?? $price) : null,
            'has_discount' => $priceVisible && $hasDiscount,
            'discount_percent' => $priceVisible && $hasDiscount ? (int) round((1 - $salePrice / $price) * 100) : 0,
            'deal' => $priceVisible ? $this->dealFor($product) : null,
            'stock' => $stock,
            'reorder_level' => (int) $product->reorder_level,
            // The ERP's own low-stock rule (stock <= reorder level), not a website guess.
            'stock_status' => match (true) {
                $stock <= 0 => $isPreorder ? 'preorder' : 'out_of_stock',
                $product->isLowStock() => 'low_stock',
                default => 'in_stock',
            },
            // The owner's own label (in_stock | incoming | on_request), "on_request" for a sold-out product when the site
            // keeps those (soldOutOnRequest), or null while the product follows the stock (then `stock_status` is the answer).
            'availability' => $this->availabilityFor($product, $stock, $isPreorder),
            'lead_time' => $product->translated('lead_time'),
            // The first rows of the specification table, for the key facts a listing card prints under the name.
            'key_specs' => $product->specs->take(self::CARD_SPEC_COUNT)->map(fn (ProductSpec $spec): array => [
                'label' => $spec->translated('label'),
                'value' => $spec->translated('value'),
            ])->values()->all(),
            'is_preorder' => $isPreorder,
            // A variable product's stock is the sum of its active variants (see ProductVariant).
            // A quotation-only product (price hidden) is never bought through the cart.
            'orderable' => $priceVisible && ($stock > 0 || $isPreorder),
            'moq' => $product->effectiveMoq(),
            // The minimum order as the owner words it ("31 pcs (1 Pallet)"), in the visitor's language; null when none was written.
            'moq_text' => $product->translated('moq_text'),
            'tier_prices' => $priceVisible ? $product->normalizedTiers() : [],
            'has_variants' => (bool) $product->has_variants,
            // Live Offers → Collection kinds the product is in (flash_sale / trending / new_arrivals): drives the "New" badge.
            'collection_kinds' => $this->kindsFor($product),
            'rating' => [
                'average' => isset($product->approved_reviews_avg) ? round((float) $product->approved_reviews_avg, 1) : null,
                'count' => (int) ($product->approved_reviews_count ?? 0),
            ],
            'created_at' => $product->created_at?->toIso8601String(),
            // When the product was last saved (the website's sitemap tells search engines when each product changed).
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Product $product): array
    {
        $variants = $product->has_variants ? $product->activeVariants()->get() : collect();
        $stock = (int) $product->stock;
        $isPreorder = (bool) $product->is_preorder;
        // Same bounds the Blade product page and cart enforce.
        $maxOrderQuantity = $isPreorder
            ? max($stock, StorefrontCart::PREORDER_STOCK_CEILING)
            : max(1, $stock);

        $related = $this->visibleProducts()
            ->where('id', '!=', $product->getKey())
            ->when($product->category_id, fn (Builder $query) => $query->where('category_id', $product->category_id))
            ->latest()
            ->limit(4)
            ->get();

        return $this->card($product) + [
            'description_html' => RichText::html($product->translated('description')),
            'description_text' => RichText::text($product->translated('description')),
            'weight_kg' => $product->weight_kg !== null ? (float) $product->weight_kg : null,
            'gallery_urls' => Media::urls(collect([$product->image])->merge($product->gallery_images ?? []), $this->company),
            'video_url' => Media::url($product->video_path, $this->company),
            'variants' => $variants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->getKey(),
                'sku' => $variant->sku ?: $product->sku,
                'options' => $variant->options ?? [],
                'label' => $variant->websiteLabel(),
                'price' => $product->showsPriceOnWebsite() ? $variant->effectiveSalePrice() : null,
                'stock' => (int) $variant->stock,
                'weight_kg' => $variant->effectiveWeightKg(),
                'image_urls' => Media::urls($variant->images ?? [], $this->company),
            ])->values()->all(),
            'min_order_quantity' => min($product->effectiveMoq(), $maxOrderQuantity),
            'max_order_quantity' => $maxOrderQuantity,
            'preorder' => $isPreorder ? ['advance_percent' => $product->preorderAdvancePercent()] : null,
            'reviews' => $product->reviews()->approved()->latest()->limit(10)->get()
                ->map(fn (ProductReview $review): array => [
                    'customer_name' => $review->customer_name,
                    'title' => $review->title,
                    'author_role' => $review->author_role,
                    'company' => $review->company_name,
                    'rating' => (int) $review->rating,
                    'comment' => $review->comment,
                    'photo_url' => Media::url($review->photo, $this->company),
                    'created_at' => $review->created_at?->toIso8601String(),
                ])->all(),
            'related' => $related->map(fn (Product $item): array => $this->card($item))->all(),
            'specs' => $this->specRows($product),
            'documents' => $product->documents->map(fn (ProductDocument $document): array => [
                'kind' => $document->kind,
                'title' => $document->displayTitle(),
                'url' => Media::url($document->path, $this->company),
            ])->filter(fn (array $document): bool => filled($document['url']))->values()->all(),
            // The admin's own SEO text when there is one, else what the page itself says.
            'seo' => [
                'title' => $this->filledOr($product->translated('meta_title'), $product->translated('name')),
                'description' => $this->filledOr(
                    $product->translated('meta_description'),
                    Str::limit(RichText::text($product->translated('description')), 160, ''),
                ),
            ],
        ];
    }

    /**
     * Every row of the product's specification table in the visitor's language. A listing that filters on the rows
     * itself (the Tasneem Knit machine list filters on gauge and cylinder diameter) asks for them with
     * `GET /products?include=specs`.
     *
     * @return list<array{label: ?string, value: ?string}>
     */
    public function specRows(Product $product): array
    {
        $product->loadMissing('specs');

        return $product->specs->map(fn (ProductSpec $spec): array => [
            'label' => $spec->translated('label'),
            'value' => $spec->translated('value'),
        ])->values()->all();
    }

    private function blankToNull(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    private function filledOr(?string $value, ?string $fallback): ?string
    {
        return filled($value) ? $value : $fallback;
    }

    /** @return list<array<string, mixed>> */
    public function categories(): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with('parent')
            ->withCount(['products as visible_products_count' => fn (Builder $query) => $query
                ->where('is_active', true)
                ->where('status', Product::STATUS_AVAILABLE)
                ->listedOnWebsite($this->soldOutOnRequest())])
            ->orderBy('name')
            ->get();
        $active = $categories->keyBy('id');

        return $categories
            ->map(fn (Category $category): array => [
                'id' => $category->getKey(),
                'name' => $category->translated('name'),
                'slug' => $category->slug,
                'description' => $category->translated('description'),
                'tagline' => $category->translated('tagline'),
                'image_url' => Media::url($category->image, $this->company),
                'icon' => $category->icon,
                'products_count' => (int) $category->visible_products_count,
                // Tasneem move, step 2a: the main category this one sits under (null = a main category), one short
                // fact and the labels for the category card. An inactive parent is sent as null, like a missing one.
                'parent' => $category->parent && $category->parent->is_active ? [
                    'id' => $category->parent->getKey(),
                    'slug' => $category->parent->slug,
                ] : null,
                // 1 = main category, 2 = under a main one, 3 = under a level-2 one (at most three levels, 2026-12-18),
                // counted along active categories only, like `parent`.
                'depth' => count(Category::pathIn($active, (int) $category->getKey())),
                'key_fact' => $this->blankToNull($category->translated('key_fact')),
                'tags' => $category->tagList(),
                // The website keeps its bundled design picture until the category is saved after that design's release.
                'updated_at' => $category->updated_at?->toIso8601String(),
            ])->values()->all();
    }

    /**
     * The brands of the visible products (the products' Brand field, letter case and outer spaces ignored), each with
     * its logo and "Top brands" place from the website's row (Website Content → Brands; ZamZam Gadget site, 2026-12-18).
     * The owner's top brands come first in the owner's order, then the rest by name. A brand without a visible product
     * is left out, logo or not.
     *
     * @return list<array{name: string, slug: string, logo_url: ?string, products_count: int, featured: bool}>
     */
    public function brands(bool $featuredOnly = false): array
    {
        $counts = Product::query()
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->listedOnWebsite($this->soldOutOnRequest())
            ->whereNotNull('brand')
            ->whereRaw("TRIM(brand) <> ''")
            ->selectRaw('LOWER(TRIM(brand)) as brand_key, MIN(TRIM(brand)) as brand_name, COUNT(*) as products_count')
            ->groupByRaw('LOWER(TRIM(brand))')
            ->get();

        $logos = [];

        foreach ((array) (StorefrontSetting::nextjsFor((int) $this->company->getKey())?->brand_logos ?? []) as $position => $row) {
            $key = is_array($row) ? mb_strtolower(trim((string) ($row['brand'] ?? ''))) : '';

            if ($key !== '' && ! isset($logos[$key])) {
                $logos[$key] = ['position' => $position, 'logo' => is_string($row['logo'] ?? null) ? $row['logo'] : null];
            }
        }

        return $counts
            ->map(fn ($row): array => [
                'name' => (string) $row->brand_name,
                'slug' => Str::slug((string) $row->brand_name),
                'logo_url' => Media::url($logos[$row->brand_key]['logo'] ?? null, $this->company),
                'products_count' => (int) $row->products_count,
                'featured' => isset($logos[$row->brand_key]),
                'position' => $logos[$row->brand_key]['position'] ?? PHP_INT_MAX,
            ])
            ->filter(fn (array $brand): bool => ! $featuredOnly || $brand['featured'])
            ->sortBy([['position', 'asc'], [fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name'])]])
            ->map(fn (array $brand): array => array_diff_key($brand, ['position' => true]))
            ->values()
            ->all();
    }

    /**
     * The brand names whose slug is $slug (for `GET /products?brand=` given a slug from `GET /brands`).
     *
     * @return list<string>
     */
    public function brandNamesForSlug(string $slug): array
    {
        return collect($this->brands())
            ->filter(fn (array $brand): bool => $brand['slug'] === $slug)
            ->map(fn (array $brand): string => mb_strtolower($brand['name']))
            ->values()
            ->all();
    }

    /**
     * Live collections (Flash Sale first, then Trending, New Arrivals) with
     * their visible products in the admin's order. Collections with no
     * visible product are dropped, like an empty homepage carousel.
     *
     * @return list<array<string, mixed>>
     */
    public function collections(?string $kind = null): array
    {
        $offers = $this->liveCollections($kind);
        $products = $this->visibleProducts()
            ->whereIn('id', $offers->flatMap(fn (Offer $offer) => $offer->items->pluck('product_id'))->unique()->all())
            ->get()
            ->keyBy('id');

        return $offers->map(function (Offer $offer) use ($products): ?array {
            $cards = $offer->items
                ->map(fn ($item) => $products->get($item->product_id))
                ->filter()
                ->map(fn (Product $product): array => $this->card($product))
                ->values();

            if ($cards->isEmpty()) {
                return null;
            }

            return [
                'id' => $offer->getKey(),
                'kind' => $offer->collection_kind,
                'kind_slug' => self::kindSlug($offer->collection_kind),
                'title' => $offer->translated('title'),
                'slug' => $offer->slug,
                'short_description' => $offer->translated('short_description'),
                'cover_image_url' => Media::url($offer->cover_image, $this->company),
                'starts_at' => $offer->starts_at?->toIso8601String(),
                'ends_at' => $offer->ends_at?->toIso8601String(),
                'products' => $cards->all(),
            ];
        })->filter()->values()->all();
    }

    /** @return Collection<int, Offer> */
    protected function liveCollections(?string $kind = null): Collection
    {
        // Loaded once per request: collections() and deals() both need them.
        $this->live ??= Offer::query()
            ->liveCollections()
            ->with(['items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'), 'items.product'])
            ->get()
            ->sortBy(fn (Offer $offer): array => [
                array_search($offer->collection_kind, array_values(self::KIND_SLUGS), true),
                -$offer->getKey(),
            ])
            ->values();

        return $kind ? $this->live->where('collection_kind', $kind)->values() : $this->live;
    }

    /** @return list<string> */
    protected function kindsFor(Product $product): array
    {
        if ($this->kinds === null) {
            $this->kinds = [];

            foreach ($this->liveCollections() as $offer) {
                foreach ($offer->items as $item) {
                    $this->kinds[$item->product_id][$offer->collection_kind] = $offer->collection_kind;
                }
            }
        }

        return array_values($this->kinds[$product->getKey()] ?? []);
    }

    /**
     * The live Collection deal for a product, or null. A product with variations
     * never has one: like wholesale tiers, a deal applies to the base product
     * price only, and a variation keeps its own price.
     *
     * @return array<string, mixed>|null
     */
    public function dealFor(Product $product): ?array
    {
        return $product->has_variants ? null : ($this->deals()[$product->getKey()] ?? null);
    }

    /**
     * The unit price the server charges for one cart line — the single price
     * rule behind the storefront API checkout (the browser never sends a price):
     *
     *  1. a variation keeps its own price;
     *  2. otherwise a live Collection deal price wins (owner decision 2026-10-04);
     *  3. otherwise the deepest wholesale tier reached by $quantity;
     *  4. otherwise the normal selling price.
     */
    public function unitPrice(Product $product, ?ProductVariant $variant, int $quantity): float
    {
        if ($variant) {
            return $variant->effectiveSalePrice();
        }

        return (float) ($this->dealFor($product)['price'] ?? $product->priceForQuantity($quantity));
    }

    /**
     * product_id => the live deal that applies (Flash Sale wins over the other
     * kinds when a product is in several). Only items with a deal price count.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function deals(): array
    {
        if ($this->deals !== null) {
            return $this->deals;
        }

        $this->deals = [];

        foreach ($this->liveCollections() as $offer) {
            foreach ($offer->items as $item) {
                if ($item->deal_price === null || isset($this->deals[$item->product_id])) {
                    continue;
                }

                // A deal must beat the normal selling price; otherwise it is a typo,
                // and charging it would overcharge the customer.
                $product = $item->product;
                $normal = (float) ($product?->sale_price ?? $product?->price ?? 0);

                if (! $product || (float) $item->deal_price >= $normal) {
                    continue;
                }

                $this->deals[$item->product_id] = [
                    'price' => (float) $item->deal_price,
                    'kind' => $offer->collection_kind,
                    'collection_id' => $offer->getKey(),
                    'ends_at' => $offer->ends_at?->toIso8601String(),
                ];
            }
        }

        return $this->deals;
    }
}
