<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Support\StorefrontApi\Media;
use App\Support\StorefrontApi\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a visitor of a reseller's StorX store sees: that reseller's products at that reseller's prices, with nothing
 * about the company behind it. Never add a cost, a wholesale rate, a tier or the company's name to these shapes.
 * ResellerPricing must be active (ResolveStorxStore).
 */
class ResellerStoreCatalog
{
    private const NEW_DAYS = 30;

    /** @var list<int>|null */
    protected ?array $unpriced = null;

    public function __construct(protected ResellerCatalogService $catalog, protected ResellerPricing $pricing) {}

    /** The products on sale in this store, newest first is up to the caller. */
    public function query(Customer $reseller): Builder
    {
        return $this->catalog->query()
            ->whereIn('products.id', $this->picks($reseller))
            ->whereNotIn('products.id', $this->unpriced($reseller))
            ->with(['category', 'activeVariants'])
            ->withCount(['reviews as approved_reviews_count' => fn (Builder $query) => $query->approved()])
            ->withAvg(['reviews as approved_reviews_avg' => fn (Builder $query) => $query->approved()], 'rating');
    }

    /** @return array<string, mixed> */
    public function card(Product $product, Company $company): array
    {
        $prices = $this->variants($product)->map(fn (ProductVariant $variant): float => $variant->effectiveSalePrice());
        $price = $product->has_variants ? (float) $prices->min() : round($product->selling_price, 2);
        $regular = $product->has_variants ? 0.0 : (float) $product->price;

        return [
            'slug' => $product->slug,
            'name' => $product->translated('name'),
            'category' => $product->category?->is_active ? ['slug' => $product->category->slug, 'name' => $product->category->translated('name')] : null,
            'image' => $this->photo($product, $company),
            'price' => $price,
            // The variations cost different amounts: "price" is the lowest.
            'from' => $prices->unique()->count() > 1,
            'old_price' => $regular > $price ? round($regular, 2) : null,
            'off_percent' => $regular > $price ? (int) floor((1 - $price / $regular) * 100) : 0,
            'has_options' => (bool) $product->has_variants,
            'in_stock' => (int) $product->stock > 0,
            'preorder' => (bool) $product->is_preorder,
            'is_new' => (bool) $product->created_at?->gt(now()->subDays(self::NEW_DAYS)),
            'rating' => $product->approved_reviews_count > 0
                ? ['average' => round((float) $product->approved_reviews_avg, 1), 'count' => (int) $product->approved_reviews_count]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Product $product, Customer $reseller, Company $company): array
    {
        $text = RichText::text($product->translated('description'));
        $related = $this->query($reseller)->whereKeyNot($product->getKey())
            ->when($product->category_id, fn (Builder $query, $id) => $query->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [(int) $id]))
            ->latest()->latest('id')->limit(5)->get();

        return $this->card($product, $company) + [
            'images' => Media::urls(collect([$product->image])->merge($product->gallery_images ?? [])->filter()->unique(), $company),
            'summary' => trim((string) $product->translated('short_description')) ?: Str::limit((string) $text, 200),
            'description_html' => RichText::html($product->translated('description')),
            'specs' => $product->specs->map(fn ($spec): array => ['label' => $spec->translated('label'), 'value' => $spec->translated('value')])->values()->all(),
            'options' => $this->variants($product)->map(fn (ProductVariant $variant): array => [
                'id' => (int) $variant->getKey(),
                'name' => $variant->websiteLabel() ?: '#'.$variant->getKey(),
                'price' => $variant->effectiveSalePrice(),
                'in_stock' => (int) $variant->stock > 0,
                'image' => Media::url($variant->images[0] ?? null, $company),
            ])->values()->all(),
            // Every store shows the company's text until resellers can write their own, so search engines are told to skip it.
            'own_text' => false,
            'related' => $related->map(fn (Product $item): array => $this->card($item, $company))->all(),
        ];
    }

    /** The categories this store has something in, largest first, each with a photo. */
    public function categories(Customer $reseller, Company $company): array
    {
        $products = $this->query($reseller)->whereNotNull('category_id')->latest()->latest('id')->get(['products.id', 'category_id', 'image', 'gallery_images']);
        $groups = $products->groupBy('category_id');

        return Category::query()->where('is_active', true)->whereIn('id', $groups->keys())->get()
            ->map(fn (Category $category): array => [
                'slug' => $category->slug,
                'name' => $category->translated('name'),
                'image' => Media::url($category->image, $company)
                    ?? $groups[$category->getKey()]->map(fn (Product $product): ?string => $this->photo($product, $company))->filter()->first(),
                'count' => $groups[$category->getKey()]->count(),
            ])
            ->sortBy([['count', 'desc'], ['name', 'asc']])->values()->all();
    }

    protected function photo(Product $product, Company $company): ?string
    {
        return Media::url($product->image ?: ($product->gallery_images[0] ?? null), $company);
    }

    /** The variations that have a selling price in this store. @return Collection<int, ProductVariant> */
    protected function variants(Product $product): Collection
    {
        return $product->has_variants
            ? $product->activeVariants->reject(fn (ProductVariant $variant): bool => $this->pricing->variantBlocked($variant))->values()
            : collect();
    }

    protected function picks(Customer $reseller): Builder
    {
        return ResellerProduct::query()->where('customer_id', $reseller->getKey())->where('is_active', true)->select('product_id');
    }

    /** Picked products nothing can be charged for: no variation with a selling price, or a price of 0. @return list<int> */
    protected function unpriced(Customer $reseller): array
    {
        return $this->unpriced ??= Product::query()->whereIn('id', $this->picks($reseller))
            ->where(fn (Builder $query) => $query->where('has_variants', true)->orWhereRaw('COALESCE(sale_price, price, 0) <= 0'))
            ->with('activeVariants')->get()
            ->filter(fn (Product $product): bool => $product->has_variants ? $this->variants($product)->isEmpty() : $product->selling_price <= 0)
            ->modelKeys();
    }
}
