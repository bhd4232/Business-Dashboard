{{--
    Market Hub reseller store front page (the first page of /store/{slug}, the reseller's subdomain or own domain).
    Drawn from the reseller's own data only (DESIGN.md §4, "Reseller store data"):
      hero          the reseller's banner + welcome text + store name (storefront/partials/reseller-banner data);
                    without a banner a dark card with the name, the logo and a "Shop now" button
      categories    circles of the categories the store carries
      deals         the discounted products of this page (selling price below the regular price); hidden when none
      best picks    a chip-tab rail of this page's products by category
      all products  the full grid with sort and pagination (#mh-all-products)
    Variables from products/index: $storeReseller, $chipCategories, $sortOptions (+ the page's data).
--}}
@php
    $storeName = $storeReseller->resellerStoreName();
    $storeBanner = $storeReseller->resellerBannerUrl();
    $storeWelcome = trim((string) $storeReseller->reseller_welcome_text);
    $storeLogo = $storeReseller->resellerLogoUrl();
    $storeLogoDark = $storeReseller->resellerLogoDarkUrl();
    $baseProductsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug ?? null);
    $allProductsAnchor = '#mh-all-products';
    $pageProducts = $products->getCollection();

    // Deals: the same discount rule as the product card (selling price below the regular price).
    $dealProducts = $pageProducts
        ->filter(function ($dealProduct): bool {
            $compare = (float) ($dealProduct->price ?? 0);
            $selling = (float) $dealProduct->selling_price;

            return $compare > 0 && $selling > 0 && $selling < $compare;
        })
        ->sortByDesc(fn ($dealProduct): float => 1 - ((float) $dealProduct->selling_price / (float) $dealProduct->price))
        ->values();
    $bestDealPercent = $dealProducts->isNotEmpty()
        ? (int) round((1 - ((float) $dealProducts->first()->selling_price / (float) $dealProducts->first()->price)) * 100)
        : 0;
    $dealFeatured = $dealProducts->count() >= 5;
    $dealShown = $dealProducts->take($dealFeatured ? 7 : 10);

    // Best picks: this page's products, one chip per category the page holds.
    $pickTabs = collect([[
        'label' => __('All'),
        'products' => $pageProducts->take(15),
        'badges' => [],
        'url' => $baseProductsUrl,
    ]]);
    $pageProducts
        ->filter(fn ($pickProduct): bool => $pickProduct->category !== null)
        ->groupBy('category_id')
        ->sortByDesc(fn ($group) => $group->count())
        ->take(7)
        ->each(function ($group) use (&$pickTabs, $previewSlug): void {
            $pickCategory = $group->first()->category;
            $pickTabs->push([
                'label' => $pickCategory->name,
                'products' => $group->take(15)->values(),
                'badges' => [],
                'url' => \App\Support\StorefrontUrl::route('categories.show', [$pickCategory->slug], $previewSlug ?? null),
            ]);
        });
    // The rail repeats the grid below, so it only earns its place when the chips actually filter something.
    $showPicks = $pickTabs->count() > 2 && $pageProducts->count() > 5;

    // Without a banner the dark card shows a few of the store's own product photos.
    $heroPictures = $pageProducts->filter(fn ($heroProduct): bool => filled($heroProduct->image))->take(3)->values();
@endphp

<div data-mh-store-home>
    {{-- Hero --}}
    <section class="mh-container mt-5 lg:mt-8" aria-labelledby="mh-store-title">
        <div class="mh-hero {{ ! $storeBanner && $bestDealPercent === 0 ? 'is-single' : '' }}" data-mh-store-hero @if ($storeBanner || $storeWelcome !== '') data-reseller-banner @endif>
            @if ($storeBanner)
                <div class="mh-banner mh-hero-main is-image-only mh-store-banner">
                    <picture class="mh-banner-fill">
                        <img src="{{ $storeBanner }}" alt="{{ $storeName }}" width="1600" height="850" decoding="async" fetchpriority="high" loading="eager">
                    </picture>
                </div>
                <div class="mh-banner mh-hero-side mh-store-side">
                    <div class="mh-banner-copy">
                        @if ($storeLogo)
                            <span class="mh-store-logo">
                                <img class="{{ $storeLogoDark ? 'dark:hidden' : '' }}" src="{{ $storeLogo }}" alt="" width="96" height="96" decoding="async">
                                @if ($storeLogoDark)
                                    <img class="hidden dark:block" src="{{ $storeLogoDark }}" alt="" width="96" height="96" decoding="async">
                                @endif
                            </span>
                        @endif
                        <span class="mh-banner-eyebrow">{{ __('Welcome to') }}</span>
                        <h1 class="mh-banner-title mh-store-name" id="mh-store-title">{{ $storeName }}</h1>
                        @if ($storeWelcome !== '')
                            <p class="mh-banner-text mh-store-welcome">{{ $storeWelcome }}</p>
                        @endif
                        <a class="mh-btn mh-btn-white mt-3" href="{{ $allProductsAnchor }}">{{ __('Shop now') }}</a>
                    </div>
                </div>
            @else
                <div class="mh-banner mh-hero-main mh-store-fallback">
                    <div class="mh-banner-copy">
                        <span class="mh-banner-eyebrow">{{ __('Welcome to') }}</span>
                        <h1 class="mh-banner-title mh-store-name" id="mh-store-title">{{ $storeName }}</h1>
                        @if ($storeWelcome !== '')
                            <p class="mh-banner-text mh-store-welcome">{{ $storeWelcome }}</p>
                        @endif
                        <a class="mh-btn mh-btn-primary mt-2 lg:mt-4" href="{{ $allProductsAnchor }}">{{ __('Shop now') }}</a>
                    </div>
                    <div class="mh-store-fallback-media" aria-hidden="true">
                        @if ($heroPictures->count() >= 2)
                            <div class="mh-store-collage" data-count="{{ $heroPictures->count() }}">
                                @foreach ($heroPictures as $heroPicture)
                                    <span><img src="{{ \App\Support\CompanyMedia::publicUrl($heroPicture->image, $company) }}" alt="" width="400" height="400" decoding="async" @if ($loop->first) fetchpriority="high" loading="eager" @else loading="lazy" @endif></span>
                                @endforeach
                            </div>
                        @elseif ($storeLogo)
                            <span class="mh-store-logo is-large">
                                <img class="{{ $storeLogoDark ? 'dark:hidden' : '' }}" src="{{ $storeLogo }}" alt="" width="200" height="200" decoding="async">
                                @if ($storeLogoDark)
                                    <img class="hidden dark:block" src="{{ $storeLogoDark }}" alt="" width="200" height="200" decoding="async">
                                @endif
                            </span>
                        @elseif ($heroPictures->isNotEmpty())
                            <div class="mh-store-collage" data-count="1">
                                <span><img src="{{ \App\Support\CompanyMedia::publicUrl($heroPictures->first()->image, $company) }}" alt="" width="400" height="400" decoding="async" fetchpriority="high" loading="eager"></span>
                            </div>
                        @else
                            <span class="mh-store-logo is-large is-initial">{{ mb_strtoupper(mb_substr($storeName, 0, 1)) }}</span>
                        @endif
                    </div>
                </div>
                @if ($bestDealPercent > 0)
                    <a class="mh-banner mh-hero-side mh-store-side" href="#mh-deals-title">
                        <div class="mh-banner-copy">
                            <span class="mh-banner-eyebrow">{{ __('Deals') }}</span>
                            <p class="mh-banner-title">{{ __('Up to :percent% off', ['percent' => $bestDealPercent]) }}</p>
                            <p class="mh-banner-text">{{ trans_choice(':count product on sale|:count products on sale', $dealProducts->count(), ['count' => $dealProducts->count()]) }}</p>
                            <span class="mh-btn mh-btn-white mt-3" aria-hidden="true">{{ __('See deals') }}</span>
                        </div>
                    </a>
                @endif
            @endif
        </div>
    </section>

    {{-- Categories the store carries --}}
    @include('storefront.themes.market-hub.partials.category-circles', [
        'categories' => $chipCategories,
        'company' => $company,
        'previewSlug' => $previewSlug ?? null,
        'title' => null,
        'viewAllUrl' => $baseProductsUrl,
    ])

    {{-- Deals: this page's discounted products --}}
    @if ($dealShown->isNotEmpty())
        <section class="mh-section" aria-labelledby="mh-deals-title" data-mh-store-deals>
            <div class="mh-container">
                <div class="mh-panel">
                    @include('storefront.themes.market-hub.partials.section-heading', [
                        'title' => __('Deals'),
                        'url' => null,
                        'urlLabel' => null,
                        'id' => 'mh-deals-title',
                        'tag' => 'h2',
                        'aside' => '<span class="mh-badge mh-badge-sale mh-deal-pill">'.e(__('Up to :percent% off', ['percent' => $bestDealPercent])).'</span>',
                    ])
                    <ul class="mh-grid mh-deals-grid {{ $dealFeatured ? 'has-featured' : '' }}">
                        @foreach ($dealShown as $dealProduct)
                            <li class="min-w-0">
                                @include('storefront.themes.market-hub.partials.product-card', [
                                    'product' => $dealProduct,
                                    'company' => $company,
                                    'previewSlug' => $previewSlug ?? null,
                                    'badges' => [],
                                    'featured' => $dealFeatured && $loop->first,
                                    'showCategory' => false,
                                    'imageLoading' => 'lazy',
                                ])
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-6 flex justify-center lg:mt-8">
                        <a class="mh-btn mh-btn-white mh-btn-shadow" href="{{ $allProductsAnchor }}">{{ __('See all products (:count)', ['count' => $products->total()]) }}</a>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Best picks: chip tabs by category --}}
    @if ($showPicks)
        @include('storefront.themes.market-hub.partials.product-rail', [
            'tabs' => $pickTabs->all(),
            'title' => __('Best picks'),
            'key' => 'store-picks',
            'company' => $company,
            'previewSlug' => $previewSlug ?? null,
            'viewAllUrl' => $baseProductsUrl,
            'panel' => false,
        ])
    @endif

    {{-- All products --}}
    <section class="mh-section mh-container scroll-mt-6" id="mh-all-products" aria-labelledby="mh-all-products-title" data-mh-store-products>
        @include('storefront.themes.market-hub.partials.section-heading', [
            'title' => __('All products'),
            'url' => null,
            'urlLabel' => null,
            'id' => 'mh-all-products-title',
            'tag' => 'h2',
            'aside' => null,
        ])
        @include('storefront.themes.market-hub.partials.catalog.toolbar', [
            'sortAction' => request()->url().$allProductsAnchor,
        ])
        @include('storefront.themes.market-hub.partials.catalog.product-grid', [
            'baseProductsUrl' => $baseProductsUrl,
            'clearFiltersUrl' => null,
        ])
    </section>
</div>
