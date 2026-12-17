{{--
    Market Hub company home page (docs/storefront-redesign DESIGN.md §3 items 4-14, §4; PLAN.md P1).
    Data from HomeController: $company, $setting, $categories, $products (the newest 23), $productCount (all products a
    visitor can buy), $carousels (ProductCarousel::forHomepage(), with ratings), $slides (StorefrontSlide::forCompanyTheme()).

    Where each section's data comes from (every section is left out when it has no data):
      Popular categories      $categories
      Hero / promo row / wide slides 1-2 / 3-5 / 6 (partials/hero)
      Deals panel             the first homepage carousel (its title; up to 7 products, the first one large).
                              Without carousels: the newest products that are on sale (selling price below the regular
                              price), titled "Top deals"; those then stay out of New arrivals.
                              The red countdown shows only while the store's Offer Countdown (offer_title +
                              offer_ends_at, StorefrontSetting::hasActiveOffer()) runs.
      Popular searches        $categories as chips
      Best sellers rail       the second carousel (its title), with category chip tabs
      Suggested today         every carousel between the second and the last one, one pill tab per carousel
      Featured band           the last carousel when there are three or more: its first product large on the left,
                              the next ones in a 3-card slider
      New arrivals            $products (newest first), with category chip tabs
    The CTA band and the trust row are part of the layout's footer, so they are not repeated here.
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@section('content')
    @php
        $previewSlug = $previewSlug ?? null;
        $homeProductsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug);
        $homeCategories = collect($categories ?? [])->values();
        $homeProducts = collect($products ?? [])->values();
        $homeCarousels = collect($carousels ?? [])->filter(fn ($carousel): bool => collect($carousel->products)->isNotEmpty())->values();

        // Carousels in their admin order: 1st = deals, 2nd = best sellers, last (3 or more) = featured band, the
        // ones in between = suggested-today tabs. A featured band needs a large product plus at least one card.
        $dealsCarousel = $homeCarousels->get(0);
        $bestCarousel = $homeCarousels->get(1);
        $otherCarousels = $homeCarousels->slice(2)->values();
        $featuredCarousel = $otherCarousels->isNotEmpty() && $otherCarousels->last()->products->count() >= 2
            ? $otherCarousels->pop()
            : null;
        $suggestedCarousels = $otherCarousels;

        if ($dealsCarousel) {
            $dealsTitle = $dealsCarousel->title;
            $dealsProducts = $dealsCarousel->products->take(7)->values();
            $dealsFromProducts = false;
        } else {
            $dealsTitle = __('Top deals');
            $dealsProducts = $homeProducts
                ->filter(fn ($product): bool => (float) $product->price > 0 && (float) $product->selling_price > 0 && (float) $product->selling_price < (float) $product->price)
                ->take(7)
                ->values();
            $dealsFromProducts = true;
        }

        $newArrivals = $dealsFromProducts
            ? $homeProducts->reject(fn ($product): bool => $dealsProducts->contains(fn ($deal): bool => $deal->is($product)))->values()
            : $homeProducts;

        // "All" plus one chip per category (most products first, at most six), only when the products span two or
        // more categories. The chips switch on the page; each category chip's "View all" opens that category.
        $homeCategoryTabs = function ($items) use ($previewSlug, $homeProductsUrl): array {
            $items = collect($items)->values();
            $tabs = [['label' => __('All'), 'products' => $items, 'badges' => [], 'url' => $homeProductsUrl]];
            $groups = $items->filter(fn ($product): bool => $product->category !== null)
                ->groupBy(fn ($product) => $product->category->getKey());

            if ($groups->count() < 2) {
                return $tabs;
            }

            foreach ($groups->sortByDesc(fn ($group): int => $group->count())->take(6) as $group) {
                $tabCategory = $group->first()->category;
                $tabs[] = [
                    'label' => $tabCategory->name,
                    'products' => $group->values(),
                    'badges' => [],
                    'url' => \App\Support\StorefrontUrl::route('categories.show', [$tabCategory->slug], $previewSlug),
                ];
            }

            return $tabs;
        };

        $homeHasContent = $homeCategories->isNotEmpty() || $homeProducts->isNotEmpty() || $homeCarousels->isNotEmpty() || collect($slides ?? [])->isNotEmpty();
    @endphp

    <div data-mh-home>
        <h1 class="sr-only">{{ $setting->meta_title ?: $company->name }}</h1>

        @include('storefront.themes.market-hub.partials.category-circles', [
            'categories' => $homeCategories,
            'company' => $company,
            'previewSlug' => $previewSlug,
            'title' => null,
            'viewAllUrl' => $homeProductsUrl,
        ])

        @include('storefront.themes.market-hub.partials.hero', [
            'slides' => $slides ?? collect(),
            'company' => $company,
            'previewSlug' => $previewSlug,
            'parts' => ['hero', 'promos'],
        ])

        @include('storefront.themes.market-hub.partials.home.deals', [
            'title' => $dealsTitle,
            'products' => $dealsProducts,
            'company' => $company,
            'previewSlug' => $previewSlug,
            'endsAt' => $setting->hasActiveOffer() ? $setting->offer_ends_at : null,
            'offerTitle' => $setting->hasActiveOffer() ? $setting->offer_title : null,
            'productCount' => $productCount ?? null,
            'allUrl' => $homeProductsUrl,
        ])

        @include('storefront.themes.market-hub.partials.home.popular-searches', [
            'categories' => $homeCategories,
            'previewSlug' => $previewSlug,
        ])

        @include('storefront.themes.market-hub.partials.hero', [
            'slides' => $slides ?? collect(),
            'company' => $company,
            'previewSlug' => $previewSlug,
            'parts' => ['wide'],
        ])

        @if ($bestCarousel)
            @include('storefront.themes.market-hub.partials.product-rail', [
                'key' => 'best-sellers',
                'title' => $bestCarousel->title,
                'tabs' => $homeCategoryTabs($bestCarousel->products->take(15)),
                'company' => $company,
                'previewSlug' => $previewSlug,
                'viewAllUrl' => $homeProductsUrl,
                'panel' => false,
            ])
        @endif

        @include('storefront.themes.market-hub.partials.home.tab-grid', [
            'key' => 'suggested',
            'title' => $suggestedCarousels->count() === 1 ? $suggestedCarousels->first()->title : __('Suggested today'),
            'tabs' => $suggestedCarousels->map(fn ($carousel): array => ['label' => $carousel->title, 'products' => $carousel->products->take(10)])->all(),
            'company' => $company,
            'previewSlug' => $previewSlug,
            'viewAllUrl' => $homeProductsUrl,
        ])

        @if ($featuredCarousel)
            @include('storefront.themes.market-hub.partials.home.featured-band', [
                'title' => $featuredCarousel->title,
                'featuredProduct' => $featuredCarousel->products->first(),
                'products' => $featuredCarousel->products->slice(1, 12)->values(),
                'company' => $company,
                'previewSlug' => $previewSlug,
            ])
        @endif

        @if ($newArrivals->isNotEmpty())
            @include('storefront.themes.market-hub.partials.product-rail', [
                'key' => 'new-arrivals',
                'title' => __('New arrivals'),
                'tabs' => $homeCategoryTabs($newArrivals->take(15)),
                'company' => $company,
                'previewSlug' => $previewSlug,
                'viewAllUrl' => $homeProductsUrl,
                'panel' => false,
            ])
        @endif

        @unless ($homeHasContent)
            <section class="mh-section" data-mh-home-empty>
                <div class="mh-container">
                    <div class="mh-panel py-12 text-center text-[var(--mh-muted)] md:py-16">
                        {{ __('No available products yet.') }}
                    </div>
                </div>
            </section>
        @endunless
    </div>
@endsection
