{{--
    Market Hub company home page (docs/storefront-redesign DESIGN.md §0 and §3; PLAN.md P1 and Phase 4).
    Data from HomeController / PreviewController: $company, $setting, $categories, $products (the newest), $productCount
    (all products a visitor can buy), $carousels (ProductCarousel::forHomepage(), with ratings), $slides
    (StorefrontSlide::forCompanyTheme()). App\Support\MarketHubHome::company() turns them into the sections, which
    partials/home/sections draws (the same page a reseller's store front page uses). Where each section's data comes
    from is written at the top of MarketHubHome.
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@section('content')
    @php
        $previewSlug = $previewSlug ?? null;
        $home = \App\Support\MarketHubHome::company(
            $company,
            $setting,
            collect($categories ?? []),
            collect($products ?? []),
            collect($carousels ?? []),
            collect($slides ?? []),
            $productCount ?? null,
            $previewSlug,
        );
    @endphp

    <h1 class="sr-only">{{ $setting->meta_title ?: $company->name }}</h1>

    @include('storefront.themes.market-hub.partials.home.sections', [
        'home' => $home,
        'company' => $company,
        'previewSlug' => $previewSlug,
    ])
@endsection
