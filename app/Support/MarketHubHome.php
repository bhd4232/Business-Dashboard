<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCarousel;
use App\Models\ResellerProduct;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontSearchTerm;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Models\StorefrontTestimonial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Everything the Market Hub home page draws, worked out once for the company site and for a reseller's store, so both
 * are the same page with their own content (owner decisions 2026-12-20, docs/storefront-redesign/DESIGN.md §0 and §3).
 *
 * Sections, top to bottom, and where their content comes from:
 *   categories   up to 10 categories with products (a reseller store: the categories it carries)
 *   banners      Market Hub slides by position: 1 hero, 2 side, 3-5 promo row, 6 wide banner, 7-9 brand cards; slides
 *                after the ninth join the hero as more slides. A reseller's own banner replaces a position (My Store).
 *   deals        the first homepage carousel (title + up to 7 products; first on sale products without carousels),
 *                with the sold bar (StorefrontSoldCounts) and the Offer Countdown when one runs
 *   trending     the most searched words (StorefrontSearchTerm), else the categories
 *   best         the second carousel, category chip tabs, badge "Best seller"
 *   suggested    the carousels between the second and the last as pill tabs, plus "70% / 50% / 30% off" tabs
 *   featured     the last carousel (three or more): its first product large, the next ones in the slider
 *   arrivals     the newest products, category chip tabs, badge "New"
 *   blog         the two newest published blog posts (company site only)
 *   testimonials the active testimonials (company site only)
 * In a reseller store the carousels keep only the reseller's products; an emptied carousel is left out and the
 * sections fall back to the reseller's own products. Every section is left out when it has nothing to show.
 */
final class MarketHubHome
{
    /** The discount tabs of "Suggest today" (owner decision 2026-12-20, item 8): at least this many percent off. */
    public const DISCOUNT_TABS = [70, 50, 30];

    public const CATEGORY_LIMIT = 10;

    /**
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Product>  $products  newest first
     * @param  Collection<int, ProductCarousel>  $carousels
     * @param  Collection<int, StorefrontSlide>  $slides
     * @return array<string, mixed>
     */
    public static function company(Company $company, StorefrontSetting $setting, Collection $categories, Collection $products, Collection $carousels, Collection $slides, ?int $productCount, ?string $previewSlug): array
    {
        $tenCategories = self::companyCategories($company, $categories);
        $discounted = self::discountedPool(Product::query());
        self::loadRatings($discounted);

        return self::build(
            company: $company,
            setting: $setting,
            categories: $tenCategories,
            products: $products->values(),
            carousels: $carousels->filter(fn (ProductCarousel $carousel): bool => $carousel->products->isNotEmpty())->values(),
            discounted: $discounted,
            banners: self::slideCards($slides, $company, $previewSlug),
            productCount: $productCount,
            previewSlug: $previewSlug,
            reseller: null,
        );
    }

    /** @return array<string, mixed> */
    public static function reseller(Company $company, StorefrontSetting $setting, Customer $reseller, ?string $previewSlug): array
    {
        $storeProductIds = ResellerProduct::query()
            ->where('customer_id', $reseller->getKey())
            ->where('is_active', true)
            ->select('product_id');

        $base = fn () => Product::query()
            ->with('category')
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy()
            ->whereIn('id', $storeProductIds);

        $products = $base()->latest()->take(60)->get();
        $productCount = $base()->count();
        $discounted = self::discountedPool($base());
        $ids = $base()->pluck('id')->map(fn ($id): int => (int) $id)->flip();

        // The company's homepage carousels, holding only the reseller's own products.
        $carousels = ProductCarousel::forHomepage()
            ->map(function (ProductCarousel $carousel) use ($ids): ProductCarousel {
                $carousel->setRelation('products', $carousel->products->filter(fn (Product $product): bool => $ids->has((int) $product->getKey()))->values());

                return $carousel;
            })
            ->filter(fn (ProductCarousel $carousel): bool => $carousel->products->isNotEmpty())
            ->values();

        self::loadRatings($products->concat($carousels->flatMap->products)->concat($discounted));

        $categoryIds = $base()->whereNotNull('category_id')->distinct()->pluck('category_id');
        $categories = Category::query()
            ->where('is_active', true)
            ->whereIn('id', $categoryIds)
            ->orderBy('name')
            ->take(self::CATEGORY_LIMIT)
            ->get();

        $slides = StorefrontSlide::forCompanyTheme($company->getKey(), $setting->storefrontTheme(), $setting->homepageTemplate(), $setting);
        $banners = self::slideCards($slides, $company, $previewSlug);
        $catalogUrl = StorefrontUrl::route('products.index', [], $previewSlug);

        foreach ($reseller->resellerBannerSlots() as $position => $own) {
            $companyCard = $banners[$position] ?? null;
            $ownText = $own['heading'] || $own['subheading'];
            // A picture of the reseller's replaces the company's card; text alone replaces only the company's text
            // (all of it, so the reseller's words never mix with the company's) and keeps the company's picture.
            $banners[$position] = [
                'image' => $own['image_url'] ?: ($companyCard['image'] ?? null),
                'mobile' => $own['image_url'] ? null : ($companyCard['mobile'] ?? null),
                'link' => $catalogUrl,
                'eyebrow' => null,
                'heading' => $own['heading'],
                'subheading' => $own['subheading'],
                'cta' => $own['cta_label'] ?? ($ownText ? __('Shop now') : null),
                'product' => null,
                'product_id' => null,
                'price' => null,
                'fit' => false,
            ];
        }

        // A company banner that points at a product this store does not sell opens the store's catalog instead.
        foreach ($banners as $position => $card) {
            if (is_int($position) && ($card['product_id'] ?? null) && ! $ids->has((int) $card['product_id'])) {
                $banners[$position]['link'] = $catalogUrl;
            }
        }

        return self::build(
            company: $company,
            setting: $setting,
            categories: $categories,
            products: $products,
            carousels: $carousels,
            discounted: $discounted,
            banners: $banners,
            productCount: $productCount,
            previewSlug: $previewSlug,
            reseller: $reseller,
        );
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, ProductCarousel>  $carousels
     * @param  Collection<int, Product>  $discounted
     * @param  array<int|string, mixed>  $banners
     * @return array<string, mixed>
     */
    private static function build(Company $company, StorefrontSetting $setting, Collection $categories, Collection $products, Collection $carousels, Collection $discounted, array $banners, ?int $productCount, ?string $previewSlug, ?Customer $reseller): array
    {
        $allUrl = StorefrontUrl::route('products.index', [], $previewSlug);

        $dealsCarousel = $carousels->get(0);
        $bestCarousel = $carousels->get(1);
        $others = $carousels->slice(2)->values();
        $featuredCarousel = $others->isNotEmpty() && $others->last()->products->count() >= 2 ? $others->pop() : null;

        $deals = $dealsCarousel
            ? ['title' => $dealsCarousel->title, 'products' => $dealsCarousel->products->take(7)->values()]
            : ['title' => __('Top deals'), 'products' => $discounted->take(7)->values()];
        StorefrontSoldCounts::apply($deals['products']);

        // Without a "best sellers" carousel the reseller's own products fill the row, so the store never looks empty.
        $bestProducts = $bestCarousel?->products ?? ($reseller ? $products->reject(fn (Product $product): bool => $deals['products']->contains(fn (Product $deal): bool => $deal->is($product)))->values() : collect());
        $best = $bestProducts->isNotEmpty()
            ? ['title' => $bestCarousel?->title ?? __('Best seller'), 'tabs' => self::categoryTabs($bestProducts->take(15), ['best'], $allUrl, $previewSlug)]
            : null;

        $suggestedTabs = $others->map(fn (ProductCarousel $carousel, int $index): array => [
            'label' => $carousel->title,
            'products' => $carousel->products->take(10)->values(),
            'badges' => [],
            'icon' => ['flame', 'bolt', 'star'][$index % 3],
        ])->all();
        foreach (self::DISCOUNT_TABS as $percent) {
            $tabProducts = $discounted->filter(fn (Product $product): bool => self::discountPercent($product) >= $percent)->take(10)->values();
            if ($tabProducts->isNotEmpty()) {
                $suggestedTabs[] = ['label' => __(':percent% off', ['percent' => $percent]), 'products' => $tabProducts, 'badges' => [], 'icon' => null];
            }
        }
        if ($suggestedTabs === [] && $reseller && $products->count() > 5) {
            $suggestedTabs[] = ['label' => __('Recommended for you'), 'products' => $products->shuffle(crc32((string) $reseller->getKey().now()->toDateString()))->take(10)->values(), 'badges' => [], 'icon' => 'flame'];
        }

        $featured = $featuredCarousel ? [
            'title' => $featuredCarousel->title,
            'product' => $featuredCarousel->products->first(),
            'products' => $featuredCarousel->products->slice(1, 12)->values(),
        ] : null;

        // A deal is not repeated in New arrivals.
        $arrivalProducts = $products->reject(fn (Product $product): bool => $deals['products']->contains(fn (Product $deal): bool => $deal->is($product)))->values();
        $arrivals = $arrivalProducts->isNotEmpty()
            ? ['title' => __('New arrivals'), 'tabs' => self::categoryTabs($arrivalProducts->take(15), ['new'], $allUrl, $previewSlug)]
            : null;

        $trending = self::trending($company, $categories, $previewSlug);

        $heroCards = collect([$banners[1] ?? null])->concat($banners['extra'] ?? [])->filter()->values();

        return [
            'isReseller' => $reseller !== null,
            'allUrl' => $allUrl,
            'productCount' => $productCount,
            'categories' => $categories,
            'hero' => $heroCards,
            'side' => $banners[2] ?? null,
            'promos' => collect([3, 4, 5])->map(fn (int $position) => isset($banners[$position]) ? $banners[$position] + ['position' => $position] : null)->filter()->values(),
            'wide' => $banners[6] ?? null,
            'brands' => collect([7, 8, 9])->map(fn (int $position) => isset($banners[$position]) ? $banners[$position] + ['position' => $position] : null)->filter()->values(),
            'deals' => $deals + [
                'endsAt' => $setting->hasActiveOffer() ? $setting->offer_ends_at : null,
                'offerTitle' => $setting->hasActiveOffer() ? $setting->offer_title : null,
            ],
            'trending' => $trending,
            'best' => $best,
            'suggested' => ['title' => count($suggestedTabs) === 1 ? $suggestedTabs[0]['label'] : __('Suggested today'), 'tabs' => $suggestedTabs],
            'featured' => $featured,
            'arrivals' => $arrivals,
            'blog' => $reseller ? collect() : self::blogPosts($company),
            'testimonials' => $reseller ? collect() : self::testimonials($company),
        ];
    }

    /**
     * The Market Hub banners by position (1-9), from the slides in their admin order; slides after the ninth are more
     * hero slides ('extra').
     *
     * @param  Collection<int, StorefrontSlide|array<string, mixed>>  $slides
     * @return array<int|string, mixed>
     */
    public static function slideCards(Collection $slides, Company $company, ?string $previewSlug): array
    {
        $slides = $slides->values();
        $productIds = $slides->map(fn ($slide) => data_get($slide, 'product_id'))->filter()->unique();
        $products = $productIds->isNotEmpty()
            ? Product::withoutGlobalScopes()->where('company_id', $company->getKey())->whereIn('id', $productIds)->get()->keyBy('id')
            : collect();

        $cards = [];
        foreach ($slides as $index => $slide) {
            $text = function (string $key) use ($slide): ?string {
                $value = $slide instanceof StorefrontSlide ? $slide->translated($key) : data_get($slide, $key);

                return filled($value) ? trim((string) $value) : null;
            };
            $image = data_get($slide, 'image_url') ?: (filled(data_get($slide, 'image')) ? CompanyMedia::publicUrl(data_get($slide, 'image'), $company) : null);
            $mobile = filled(data_get($slide, 'image_mobile')) ? CompanyMedia::publicUrl(data_get($slide, 'image_mobile'), $company) : null;
            $product = $products->get(data_get($slide, 'product_id'));
            $link = filled(data_get($slide, 'cta_url'))
                ? data_get($slide, 'cta_url')
                : ($product ? StorefrontUrl::route('products.show', [$product->slug], $previewSlug) : null);
            $card = [
                'image' => $image ?: null,
                'mobile' => $mobile ?: null,
                'link' => $link,
                'eyebrow' => $text('eyebrow'),
                'heading' => $text('heading'),
                'subheading' => $text('subheading'),
                'cta' => $text('cta_label'),
                'product' => $product?->translated('name'),
                'product_id' => $product?->getKey(),
                // "From ৳399": the linked product's selling price (the reseller's price inside a reseller store).
                'price' => $product && (float) $product->selling_price > 0 ? (float) $product->selling_price : null,
                'fit' => (bool) data_get($slide, 'fit_to_frame'),
            ];

            if (! $card['image'] && ! $card['heading'] && ! $card['subheading']) {
                continue;
            }

            if ($index < 9) {
                $cards[$index + 1] = $card;
            } else {
                $cards['extra'][] = $card;
            }
        }

        return $cards;
    }

    public static function discountPercent(Product $product): int
    {
        $compare = (float) ($product->price ?? 0);
        $selling = (float) $product->selling_price;

        return $compare > 0 && $selling > 0 && $selling < $compare ? (int) round((1 - ($selling / $compare)) * 100) : 0;
    }

    /**
     * "All" plus one chip per category (most products first, at most seven) when the products span two or more.
     *
     * @param  Collection<int, Product>  $items
     * @param  list<string>  $badges
     * @return list<array<string, mixed>>
     */
    public static function categoryTabs(Collection $items, array $badges, string $allUrl, ?string $previewSlug): array
    {
        $items = $items->values();
        $tabs = [['label' => __('All'), 'products' => $items, 'badges' => $badges, 'url' => $allUrl]];
        $groups = $items->filter(fn (Product $product): bool => $product->category !== null)->groupBy(fn (Product $product) => $product->category->getKey());

        if ($groups->count() < 2) {
            return $tabs;
        }

        foreach ($groups->sortByDesc(fn ($group): int => $group->count())->take(7) as $group) {
            $category = $group->first()->category;
            $tabs[] = [
                'label' => $category->translated('name'),
                'products' => $group->values(),
                'badges' => $badges,
                'url' => StorefrontUrl::route('categories.show', [$category->slug], $previewSlug),
            ];
        }

        return $tabs;
    }

    /** @param  Collection<int, Category>  $categories */
    private static function companyCategories(Company $company, Collection $categories): Collection
    {
        if ($categories->count() >= self::CATEGORY_LIMIT) {
            return $categories->take(self::CATEGORY_LIMIT)->values();
        }

        return Category::query()
            ->where('is_active', true)
            ->whereHas('products', fn ($query) => $query->where('is_active', true)->where('status', Product::STATUS_AVAILABLE)->availableToBuy())
            ->orderBy('name')
            ->take(self::CATEGORY_LIMIT)
            ->get();
    }

    /**
     * Products sold below their regular price, biggest discount first (the deals fallback and the "% off" tabs).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Product>  $query
     * @return Collection<int, Product>
     */
    private static function discountedPool($query): Collection
    {
        return $query
            ->with('category')
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy()
            ->where('price', '>', 0)
            ->whereNotNull('sale_price')
            ->whereColumn('sale_price', '<', 'price')
            ->latest()
            ->take(120)
            ->get()
            // The reseller's own price can differ from the company's sale price; the card's discount is what counts.
            ->filter(fn (Product $product): bool => self::discountPercent($product) > 0)
            ->sortByDesc(fn (Product $product): int => self::discountPercent($product))
            ->values();
    }

    /** @return list<array{label: string, url: string}> */
    private static function trending(Company $company, Collection $categories, ?string $previewSlug): array
    {
        $words = Schema::hasTable('storefront_search_terms') ? StorefrontSearchTerm::trendingFor((int) $company->getKey()) : collect();

        if ($words->isNotEmpty()) {
            return $words->map(fn (string $word): array => [
                'label' => mb_convert_case($word, MB_CASE_TITLE),
                'url' => StorefrontUrl::route('products.index', [], $previewSlug).'?'.http_build_query(['q' => $word]),
            ])->all();
        }

        return $categories->map(fn (Category $category): array => [
            'label' => $category->translated('name'),
            'url' => StorefrontUrl::route('categories.show', [$category->slug], $previewSlug),
        ])->values()->all();
    }

    /** @return Collection<int, StorefrontBlogPost> */
    private static function blogPosts(Company $company): Collection
    {
        try {
            return StorefrontBlogPost::query()->where('company_id', $company->getKey())->live()->take(2)->get();
        } catch (Throwable) {
            return collect();
        }
    }

    /** @return Collection<int, StorefrontTestimonial> */
    private static function testimonials(Company $company): Collection
    {
        try {
            return StorefrontTestimonial::query()->where('company_id', $company->getKey())->active()->inWebsiteOrder()->take(6)->get();
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Sets reviews_avg_rating / reviews_count (approved reviews only) with one query, as HomeController does.
     *
     * @param  Collection<int, Product>  $products
     */
    public static function loadRatings(Collection $products): void
    {
        $ids = $products->map(fn (Product $product): int => (int) $product->getKey())->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $ratings = Product::query()
            ->whereKey($ids->all())
            ->select('products.id')
            ->withAvg(['reviews as reviews_avg_rating' => fn ($query) => $query->approved()], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($query) => $query->approved()])
            ->get()
            ->keyBy('id');

        $products->each(function (Product $product) use ($ratings): void {
            $rating = $ratings->get($product->getKey());
            $product->setAttribute('reviews_avg_rating', $rating?->getAttribute('reviews_avg_rating'));
            $product->setAttribute('reviews_count', (int) ($rating?->getAttribute('reviews_count') ?? 0));
        });
    }
}
