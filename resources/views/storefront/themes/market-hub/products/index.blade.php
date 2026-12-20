{{--
    Market Hub product list (docs/storefront-redesign PLAN.md P2). Two layouts from the same controller data
    (ProductIndexController / PreviewController: $company, $setting, $category, $categories, $products, $sort,
    $search, $filters, and for Market Hub $storeCategoryIds):
      - a reseller store's front page (reseller present, no category, no search, no filter, page 1) is the same home
        page as the company's (owner decision 2026-12-20), from the reseller's products and the company's banners
        with the reseller's own in their places: App\Support\MarketHubHome::reseller() + partials/home/sections;
      - everything else (company catalog, categories, search, later pages, reseller catalog pages) is the catalog:
        partials/catalog/listing.
    Same behaviour as storefront/products/index: listing-meta-events, the GET sort form (field "sort", hidden "q"),
    store-scoped URLs with $previewSlug, the reseller banner data and the quick-add cards.
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@include('storefront.products.partials.listing-meta-events')

@php
    $previewSlug = $previewSlug ?? null;
    $filters ??= new \App\Support\StorefrontListingFilters;
    $search = $search ?? '';
    $sort = $sort ?? '';
    $storeReseller = request()->attributes->get('storefront_reseller');
    $storeCategoryIds = $storeCategoryIds ?? null;
    // A reseller store lists only the categories it carries (when the controller knows them).
    $chipCategories = $storeCategoryIds === null
        ? $categories
        : $categories->filter(fn ($chip): bool => in_array((int) $chip->getKey(), $storeCategoryIds, true))->values();
    $isStoreHome = $storeReseller
        && ! $category
        && $search === ''
        && ! $filters->active()
        && $products->currentPage() === 1;
    $sortOptions = [
        '' => __('Newest'),
        'price_asc' => __('Price: Low to high'),
        'price_desc' => __('Price: High to low'),
    ];
@endphp

@section('content')
    @if ($isStoreHome)
        @php
            $home = \App\Support\MarketHubHome::reseller($company, $setting, $storeReseller, $previewSlug);
        @endphp
        <h1 class="sr-only">{{ $storeReseller->resellerStoreName() }}</h1>
        @include('storefront.themes.market-hub.partials.home.sections', [
            'home' => $home,
            'company' => $company,
            'previewSlug' => $previewSlug,
        ])
    @else
        @include('storefront.themes.market-hub.partials.catalog.listing', [
            'chipCategories' => $chipCategories,
            'sortOptions' => $sortOptions,
        ])
    @endif
@endsection
