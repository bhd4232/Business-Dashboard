{{--
    Market Hub company home page: a minimal first version (PLAN.md F1) so the theme works end to end. Phase 2 (P1)
    replaces it with the full home page of DESIGN.md §3. Data from HomeController: $company, $setting, $categories,
    $products (newest), $carousels (ProductCarousel::forHomepage()), $slides (StorefrontSlide::forCompanyTheme()).
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@section('content')
    @php
        $previewSlug = $previewSlug ?? null;
        $homeProductsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug);
        $homeCarousels = collect($carousels ?? []);
    @endphp

    <h1 class="sr-only">{{ $setting->meta_title ?: $company->name }}</h1>

    @include('storefront.themes.market-hub.partials.category-circles', [
        'categories' => $categories,
        'title' => null,
        'viewAllUrl' => $homeProductsUrl,
    ])

    @include('storefront.themes.market-hub.partials.hero', ['slides' => $slides ?? collect(), 'parts' => ['hero', 'promos', 'wide']])

    {{-- Each homepage carousel (Storefront → Product carousels) is one product row with its own title. --}}
    @foreach ($homeCarousels as $homeCarousel)
        @include('storefront.themes.market-hub.partials.product-rail', [
            'key' => 'carousel-'.$homeCarousel->getKey(),
            'title' => $homeCarousel->title,
            'tabs' => [['label' => $homeCarousel->title, 'products' => $homeCarousel->products, 'badges' => [], 'url' => null]],
            'viewAllUrl' => $homeProductsUrl,
            'panel' => false,
        ])
    @endforeach

    @if ($products->isNotEmpty())
        <section class="mh-section" aria-labelledby="mh-home-products-title" data-mh-home-products>
            <div class="mh-container">
                @include('storefront.themes.market-hub.partials.section-heading', [
                    'title' => __('New arrivals'),
                    'url' => $homeProductsUrl,
                    'urlLabel' => null,
                    'id' => 'mh-home-products-title',
                    'tag' => 'h2',
                    'aside' => null,
                ])
                <ul class="mh-grid">
                    @foreach ($products->take(20) as $homeProduct)
                        <li class="min-w-0">
                            @include('storefront.themes.market-hub.partials.product-card', [
                                'product' => $homeProduct,
                                'badges' => [],
                                'featured' => false,
                                'showCategory' => false,
                                'imageLoading' => 'lazy',
                            ])
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
@endsection
