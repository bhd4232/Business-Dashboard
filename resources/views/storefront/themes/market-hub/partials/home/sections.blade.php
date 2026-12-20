{{--
    The Market Hub home page sections, in the order of the Figma "Home 3" frame (owner decisions 2026-12-20,
    docs/storefront-redesign/DESIGN.md §0). One page for both: the company home (home.blade.php) and a reseller's
    store front page (products/index.blade.php); App\Support\MarketHubHome works out the data for each.
    Variables: $home (array from MarketHubHome), $company, $previewSlug.
    Marker: [data-mh-home] (and [data-mh-store-home] inside a reseller store).
--}}
@php
    $homeHasContent = $home['categories']->isNotEmpty() || $home['hero']->isNotEmpty() || $home['deals']['products']->isNotEmpty()
        || $home['best'] || $home['arrivals'] || $home['featured'];
@endphp
<div data-mh-home @if ($home['isReseller']) data-mh-store-home @endif>
    @include('storefront.themes.market-hub.partials.category-circles', [
        'categories' => $home['categories'],
        'company' => $company,
        'previewSlug' => $previewSlug,
        'title' => null,
        'viewAllUrl' => $home['allUrl'],
    ])

    @include('storefront.themes.market-hub.partials.hero', ['home' => $home, 'parts' => ['hero', 'promos']])

    @include('storefront.themes.market-hub.partials.home.deals', [
        'title' => $home['deals']['title'],
        'products' => $home['deals']['products'],
        'company' => $company,
        'previewSlug' => $previewSlug,
        'endsAt' => $home['deals']['endsAt'],
        'offerTitle' => $home['deals']['offerTitle'],
        'productCount' => $home['productCount'],
        'allUrl' => $home['allUrl'],
    ])

    @include('storefront.themes.market-hub.partials.home.popular-searches', ['items' => $home['trending']])

    @include('storefront.themes.market-hub.partials.hero', ['home' => $home, 'parts' => ['wide']])

    @if ($home['best'])
        @include('storefront.themes.market-hub.partials.product-rail', [
            'key' => 'best-sellers',
            'title' => $home['best']['title'],
            'tabs' => $home['best']['tabs'],
            'company' => $company,
            'previewSlug' => $previewSlug,
            'viewAllUrl' => $home['allUrl'],
            'panel' => false,
        ])
    @endif

    @include('storefront.themes.market-hub.partials.hero', ['home' => $home, 'parts' => ['brands']])

    @include('storefront.themes.market-hub.partials.home.tab-grid', [
        'key' => 'suggested',
        'title' => $home['suggested']['title'],
        'tabs' => $home['suggested']['tabs'],
        'company' => $company,
        'previewSlug' => $previewSlug,
        'viewAllUrl' => $home['allUrl'],
    ])

    @if ($home['featured'])
        @include('storefront.themes.market-hub.partials.home.featured-band', [
            'title' => $home['featured']['title'],
            'featuredProduct' => $home['featured']['product'],
            'products' => $home['featured']['products'],
            'company' => $company,
            'previewSlug' => $previewSlug,
        ])
    @endif

    @if ($home['arrivals'])
        @include('storefront.themes.market-hub.partials.product-rail', [
            'key' => 'new-arrivals',
            'title' => $home['arrivals']['title'],
            'tabs' => $home['arrivals']['tabs'],
            'company' => $company,
            'previewSlug' => $previewSlug,
            'viewAllUrl' => $home['allUrl'],
            'panel' => false,
        ])
    @endif

    @include('storefront.themes.market-hub.partials.home.stories', [
        'posts' => $home['blog'],
        'testimonials' => $home['testimonials'],
        'company' => $company,
        'previewSlug' => $previewSlug,
    ])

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
