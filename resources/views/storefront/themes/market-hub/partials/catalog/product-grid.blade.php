{{--
    Market Hub catalog grid: 2 / 3 / 4 / 5 columns of Market Hub product cards, the empty state and the pagination.
    Variables: $products (paginator), $company, $previewSlug, $search, $category, $filters, $chipCategories,
    $baseProductsUrl, $clearFiltersUrl (?string).
--}}
@if ($products->isEmpty())
    <div class="mh-empty" data-mh-empty>
        <span class="mh-empty-icon" aria-hidden="true">
            <svg class="h-7 w-7" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z"/></svg>
        </span>
        <p class="mh-empty-title">
            @if ($search !== '')
                {{ __('No products match “:search”. Try a different search term.', ['search' => $search]) }}
            @else
                {{ __('No products found.') }}
            @endif
        </p>
        <p class="mh-empty-text">{{ __('Try another search, remove a filter or browse a category.') }}</p>
        <div class="mt-5 flex flex-wrap justify-center gap-2.5">
            @if ($filters->active() && ($clearFiltersUrl ?? null))
                <a class="mh-btn mh-btn-primary" href="{{ $clearFiltersUrl }}">{{ __('Clear all') }}</a>
            @endif
            @if ($category || $search !== '')
                <a class="mh-btn mh-btn-primary" href="{{ $baseProductsUrl }}">{{ __('View all products') }}</a>
            @endif
            @foreach ($chipCategories->take(6) as $emptyChip)
                <a class="mh-chip" href="{{ \App\Support\StorefrontUrl::route('categories.show', [$emptyChip->slug], $previewSlug ?? null) }}">{{ $emptyChip->name }}</a>
            @endforeach
        </div>
    </div>
@else
    <ul class="mh-grid" data-mh-product-grid>
        @foreach ($products as $product)
            <li class="min-w-0">
                @include('storefront.themes.market-hub.partials.product-card', [
                    'product' => $product,
                    'company' => $company,
                    'previewSlug' => $previewSlug ?? null,
                    'badges' => [],
                    'featured' => false,
                    'showCategory' => true,
                    'imageLoading' => $loop->index < 5 ? 'eager' : 'lazy',
                ])
            </li>
        @endforeach
    </ul>
@endif

@if ($products->hasPages())
    <div class="mt-10 lg:mt-14">
        {{ $products->links('storefront.themes.market-hub.partials.catalog.pagination') }}
    </div>
@endif
