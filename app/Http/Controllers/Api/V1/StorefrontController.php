<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Services\StorefrontCatalogService;
use App\Services\StorefrontSiteConfigService;
use App\Support\StorefrontApi\Media;
use App\Support\StorefrontApi\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only storefront API for the company's headless Next.js site
 * (/api/v1/storefront/*). Authenticated by the company API key and gated by
 * the "Enable Next.js site API" switch (ResolveCompanyFromApiKey +
 * EnsureNextjsSiteEnabled run first), so CompanyContext is set and every
 * query below is scoped to the calling company. Responses are
 * `{ "data": ..., "meta": ... }`, like the rest of /api/v1.
 */
class StorefrontController extends Controller
{
    public const MAX_PER_PAGE = 48;

    public const DEFAULT_PER_PAGE = 24;

    public const MAX_SLUGS = 50;

    /** The most `spec[...]` filters one product list request may carry. */
    public const MAX_SPEC_FILTERS = 6;

    public function __construct(protected CompanyContext $context) {}

    public function site(Request $request): JsonResponse
    {
        /** @var StorefrontSetting $setting */
        $setting = $request->attributes->get('storefront_setting');

        return response()->json([
            'data' => (new StorefrontSiteConfigService($this->context->company(), $setting))->build(),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalog()->categories()]);
    }

    /** The brands of the visible products with their logos; `?featured=1` = only the owner's top brands (2026-12-18). */
    public function brands(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->catalog()->brands($request->boolean('featured'))]);
    }

    /**
     * Query: category (slug), q, sort (latest|price_asc|price_desc|discount),
     * on_sale (1 = only products with a sale price below the regular price),
     * collection (flash-sale|trending|new-arrivals), slugs (comma list, for
     * refreshing cart/wishlist lines), page, per_page; brand, spec[Label]=value
     * and include=specs (Tasneem move, step 2a).
     */
    public function products(Request $request): JsonResponse
    {
        $catalog = $this->catalog();
        $query = $catalog->visibleProducts();

        if ($slugs = $this->slugList($request->query('slugs'))) {
            $products = $query->whereIn('slug', $slugs)->get()->sortBy(fn (Product $product): int => array_search($product->slug, $slugs, true))->values();

            return response()->json([
                'data' => $products->map(fn (Product $product): array => $catalog->card($product))->all(),
                'meta' => ['total' => $products->count()],
            ]);
        }

        if (filled($category = $request->query('category'))) {
            $categoryModel = Category::query()->where('is_active', true)->where('slug', (string) $category)->first();

            if (! $categoryModel) {
                return $this->error('category_not_found', 404);
            }

            // A category also lists the products of every active category under it, down to the third level
            // (Tasneem move, step 2a; three levels 2026-12-18). An inactive sub-category hides what sits under it.
            $active = Category::query()->where('is_active', true)->get(['id', 'parent_id', 'name'])->keyBy('id');
            $query->whereIn('category_id', [$categoryModel->getKey(), ...Category::descendantIdsIn($active, (int) $categoryModel->getKey())]);
        }

        // Tasneem move, step 2a: the machine list filters on the brand and on rows of the specification table
        // (`spec[Gauge]=28G&spec[Cylinder diameter]=34"`), each matched as typed, without regard to letter case.
        // `brand` is a brand name or its slug from `GET /brands` (2026-12-18).
        if (filled($brand = $request->query('brand')) && is_string($brand)) {
            $brand = trim(mb_substr($brand, 0, 120));
            $names = array_values(array_unique([mb_strtolower($brand), ...$catalog->brandNamesForSlug($brand)]));
            $query->where(fn (Builder $inner) => collect($names)->each(fn (string $name) => $inner->orWhereRaw('LOWER(TRIM(products.brand)) = ?', [$name])));
        }

        $specs = $request->query('spec');

        if (is_array($specs)) {
            foreach (array_slice($specs, 0, self::MAX_SPEC_FILTERS, true) as $label => $value) {
                if (! is_string($label) || ! is_string($value) || trim($label) === '' || trim($value) === '') {
                    continue;
                }

                $query->whereHas('specs', fn (Builder $spec) => $spec
                    ->whereRaw('LOWER(TRIM(product_specs.label)) = ?', [mb_strtolower(trim(mb_substr($label, 0, 191)))])
                    ->whereRaw('LOWER(TRIM(product_specs.value)) = ?', [mb_strtolower(trim(mb_substr($value, 0, 191)))]));
            }
        }

        if (filled($collection = $request->query('collection'))) {
            $kind = StorefrontCatalogService::KIND_SLUGS[(string) $collection] ?? null;

            if (! $kind) {
                return $this->error('invalid_collection', 422, 'collection must be one of: '.implode(', ', array_keys(StorefrontCatalogService::KIND_SLUGS)));
            }

            $query->whereIn('id', Offer::query()->liveCollections()->where('collection_kind', $kind)
                ->join('offer_items', 'offer_items.offer_id', '=', 'offers.id')->select('offer_items.product_id'));
        }

        if (($search = trim((string) $request->query('q'))) !== '') {
            $search = mb_substr($search, 0, 100);
            $banglaName = $query->getQuery()->getGrammar()->wrap('translations->name->bn');
            // The Bangla name too (the admin's Bangla version of the product name), so a Bangla search finds it.
            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhereRaw("{$banglaName} like ?", ["%{$search}%"])
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('model_number', 'like', "%{$search}%")
                ->orWhere('brand', 'like', "%{$search}%"));
        }

        if ($request->boolean('on_sale')) {
            // A product whose price is hidden is never "on sale": that would show what the price is.
            $query->where('show_price', true)->whereNotNull('sale_price')->where('price', '>', 0)->whereColumn('sale_price', '<', 'price');
        }

        match ((string) $request->query('sort')) {
            // Biggest percentage off first; products without a discount sort last, newest first.
            // Products whose price is hidden sort last by price and discount, so the order never gives their price away.
            'discount' => $query
                ->orderByRaw('CASE WHEN show_price = 1 AND sale_price IS NOT NULL AND price > 0 AND sale_price < price THEN (price - sale_price) * 1.0 / price ELSE 0 END desc')
                ->latest()
                ->orderByDesc('id'),
            'price_asc' => $query->orderByDesc('show_price')->orderByRaw('CASE WHEN show_price = 1 THEN COALESCE(sale_price, price) END asc')->orderBy('id'),
            'price_desc' => $query->orderByDesc('show_price')->orderByRaw('CASE WHEN show_price = 1 THEN COALESCE(sale_price, price) END desc')->orderBy('id'),
            default => $query->latest()->orderByDesc('id'),
        };

        $paginator = $query->paginate($this->perPage($request));
        $withSpecs = $this->includes($request, 'specs');

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Product $product): array => $withSpecs
                ? $catalog->card($product) + ['specs' => $catalog->specRows($product)]
                : $catalog->card($product))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function product(string $slug): JsonResponse
    {
        $catalog = $this->catalog();
        $product = $catalog->visibleProducts()->where('slug', $slug)->first();

        if (! $product) {
            return $this->error('product_not_found', 404);
        }

        return response()->json(['data' => $catalog->detail($product)]);
    }

    public function slides(Request $request): JsonResponse
    {
        /** @var StorefrontSetting $setting */
        $setting = $request->attributes->get('storefront_setting');
        $company = $this->context->company();

        $slides = StorefrontSlide::forCompanyTheme($company->getKey(), $setting->storefrontTheme(), $setting->homepageTemplate(), $setting);
        $products = Product::query()
            ->whereIn('id', $slides->pluck('product_id')->filter()->all())
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->get(['id', 'slug', 'name', 'translations'])
            ->keyBy('id');

        return response()->json(['data' => $slides->map(fn (StorefrontSlide $slide): array => [
            'id' => $slide->getKey(),
            'image_url' => Media::url($slide->image, $company),
            'image_mobile_url' => Media::url($slide->image_mobile, $company),
            'fit_to_frame' => (bool) $slide->fit_to_frame,
            'eyebrow' => $slide->translated('eyebrow'),
            'heading' => $slide->translated('heading'),
            'subheading' => $slide->translated('subheading'),
            'cta_label' => $slide->translated('cta_label'),
            'cta_url' => $slide->cta_url,
            'product' => ($product = $products->get($slide->product_id))
                ? ['slug' => $product->slug, 'name' => $product->translated('name')]
                : null,
            // The website keeps its bundled design slides until a slide is saved after that design's release.
            'updated_at' => $slide->updated_at?->toIso8601String(),
        ])->values()->all()]);
    }

    /** Query: kind (flash-sale|trending|new-arrivals) to return just that kind. */
    public function collections(Request $request): JsonResponse
    {
        $kind = null;

        if (filled($slug = $request->query('kind'))) {
            $kind = StorefrontCatalogService::KIND_SLUGS[(string) $slug] ?? null;

            if (! $kind) {
                return $this->error('invalid_kind', 422, 'kind must be one of: '.implode(', ', array_keys(StorefrontCatalogService::KIND_SLUGS)));
            }
        }

        return response()->json(['data' => $this->catalog()->collections($kind)]);
    }

    public function pages(Request $request): JsonResponse
    {
        $company = $this->context->company();

        return response()->json(['data' => StorefrontPage::query()->published()
            ->forSite($request->attributes->get('storefront_setting'))
            ->orderBy('sort_order')->orderBy('title')->get()
            ->map(fn (StorefrontPage $page): array => [
                'slug' => $page->slug,
                'title' => $page->translated('title'),
                'excerpt' => $page->translated('excerpt'),
                'cover_image_url' => Media::url($page->cover_image, $company),
            ])->values()->all()]);
    }

    public function page(Request $request, string $slug): JsonResponse
    {
        $page = StorefrontPage::query()->published()
            ->forSite($request->attributes->get('storefront_setting'))
            ->where('slug', $slug)->first();

        if (! $page) {
            return $this->error('page_not_found', 404);
        }

        return response()->json(['data' => [
            'slug' => $page->slug,
            'title' => $page->translated('title'),
            'excerpt' => $page->translated('excerpt'),
            'cover_image_url' => Media::url($page->cover_image, $this->context->company()),
            'content_html' => RichText::html($page->translated('content')),
            'meta_title' => $page->translated('meta_title'),
            'meta_description' => $page->translated('meta_description'),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ]]);
    }

    protected function catalog(): StorefrontCatalogService
    {
        return new StorefrontCatalogService($this->context->company());
    }

    /** Whether `?include=` (a comma list) names the given part. */
    protected function includes(Request $request, string $part): bool
    {
        $include = $request->query('include');

        return is_string($include) && in_array($part, array_map('trim', explode(',', $include)), true);
    }

    protected function perPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);

        return min(self::MAX_PER_PAGE, max(1, $perPage ?: self::DEFAULT_PER_PAGE));
    }

    /** @return list<string> */
    protected function slugList(mixed $value): array
    {
        return collect(explode(',', (string) $value))
            ->map(fn (string $slug): string => trim($slug))
            ->filter()
            ->unique()
            ->take(self::MAX_SLUGS)
            ->values()
            ->all();
    }

    protected function error(string $code, int $status, ?string $hint = null): JsonResponse
    {
        return response()->json(array_filter(['ok' => false, 'error' => $code, 'hint' => $hint], fn ($value) => $value !== null), $status);
    }
}
