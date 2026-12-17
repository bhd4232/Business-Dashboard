{{--
    Market Hub catalog (company shop, category, search, later pages and a reseller store's catalog pages):
    breadcrumb + title in a soft panel, category chips, product count + sort, the product grid and pagination.
    Uses the page's data ($company, $setting, $category, $categories, $products, $sort, $search, $filters,
    $previewSlug) plus $chipCategories and $sortOptions from products/index.
--}}
@php
    $homeUrl = \App\Support\StorefrontUrl::home($previewSlug ?? null);
    $baseProductsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug ?? null);
    $currentUrl = $category
        ? \App\Support\StorefrontUrl::route('categories.show', [$category->slug], $previewSlug ?? null)
        : $baseProductsUrl;
    // "Clear all" keeps the search term and the sort, like the Marketplace Pro catalog.
    $clearFiltersUrl = $currentUrl.(($clearQuery = http_build_query(array_filter(['q' => $search, 'sort' => $sort]))) !== '' ? '?'.$clearQuery : '');
    $heading = $search !== ''
        ? __('Results for “:search”', ['search' => $search])
        : ($category?->name ?? __('All products'));
    $eyebrow = $search !== '' ? __('Search') : ($category ? __('Category') : __('Catalog'));
    $categoryImage = $category?->image ? \App\Support\CompanyMedia::publicUrl($category->image, $company) : null;
@endphp

<div class="mh-container mt-5 lg:mt-8" data-mh-catalog>
    <section class="mh-catalog-head" aria-labelledby="mh-catalog-title">
        <div class="min-w-0">
            <nav class="mh-breadcrumb" aria-label="{{ __('Breadcrumb') }}">
                <ol>
                    <li><a href="{{ $homeUrl }}">{{ __('Home') }}</a></li>
                    @if ($category || $search !== '')
                        <li><a href="{{ $baseProductsUrl }}">{{ __('All products') }}</a></li>
                        <li aria-current="page">{{ $search !== '' ? __('Search') : $category->name }}</li>
                    @else
                        <li aria-current="page">{{ __('All products') }}</li>
                    @endif
                </ol>
            </nav>
            <p class="mh-eyebrow mt-4 lg:mt-6">{{ $eyebrow }}</p>
            <h1 class="mh-page-title" id="mh-catalog-title">{{ $heading }}</h1>
            @if ($category && filled($category->tagline))
                <p class="mh-catalog-tagline">{{ $category->tagline }}</p>
            @endif
        </div>
        @if ($categoryImage)
            <span class="mh-catalog-head-media" aria-hidden="true">
                <img src="{{ $categoryImage }}" alt="" width="160" height="160" decoding="async">
            </span>
        @endif
    </section>

    @if ($chipCategories->isNotEmpty())
        <nav class="mt-5 lg:mt-6" aria-label="{{ __('Categories') }}">
            <ul
                class="mh-scroll-x -mx-[var(--mh-gutter)] flex gap-2.5 px-[var(--mh-gutter)] pb-1 lg:mx-0 lg:flex-wrap lg:px-0"
                x-data
                x-init="$nextTick(() => { const current = $el.querySelector('[aria-current]'); if (current) { $el.scrollLeft += current.getBoundingClientRect().left - $el.getBoundingClientRect().left - 16; } })"
                data-mh-category-chips
            >
                <li class="shrink-0">
                    <a class="mh-chip" href="{{ $baseProductsUrl }}" @if (! $category) aria-current="page" @endif>{{ __('All') }}</a>
                </li>
                @foreach ($chipCategories as $chip)
                    <li class="shrink-0">
                        <a class="mh-chip" href="{{ \App\Support\StorefrontUrl::route('categories.show', [$chip->slug], $previewSlug ?? null) }}" @if ($category?->id === $chip->id) aria-current="page" @endif>{{ $chip->name }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif
</div>

<section class="mh-container mh-catalog-body" aria-label="{{ __('Products') }}">
    @include('storefront.themes.market-hub.partials.catalog.toolbar', [
        'sortAction' => null,
    ])

    @include('storefront.themes.market-hub.partials.catalog.product-grid', [
        'baseProductsUrl' => $baseProductsUrl,
        'clearFiltersUrl' => $clearFiltersUrl,
    ])
</section>
