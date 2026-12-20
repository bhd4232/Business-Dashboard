{{--
    Market Hub wishlist page (owner decision 2026-12-20, item 1). The list lives in this browser (one per store), so the
    page is drawn empty and partials/store-memory-script fills [data-mh-wishlist-grid] with the saved products' cards.
    Data from WishlistController::show(): $company, $setting.
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@section('content')
    <section class="mh-section mt-6 lg:mt-10" aria-labelledby="mh-wishlist-title" data-mh-wishlist-page>
        <div class="mh-container">
            @include('storefront.themes.market-hub.partials.section-heading', [
                'title' => __('Wishlist'),
                'url' => \App\Support\StorefrontUrl::route('products.index', [], null),
                'urlLabel' => __('Continue shopping'),
                'id' => 'mh-wishlist-title',
                'tag' => 'h1',
                'aside' => null,
            ])
            <p class="text-[var(--mh-muted)]" data-mh-wishlist-loading>{{ __('Loading…') }}</p>
            <ul class="mh-grid" data-mh-wishlist-grid></ul>
            <div class="mh-panel py-12 text-center md:py-16" data-mh-wishlist-empty hidden>
                <p class="text-lg font-semibold">{{ __('Your wishlist is empty.') }}</p>
                <p class="mt-2 text-[var(--mh-muted)]">{{ __('Tap the heart on a product to save it here.') }}</p>
                <a class="mh-btn mh-btn-primary mt-6" href="{{ \App\Support\StorefrontUrl::route('products.index', [], null) }}">{{ __('Shop now') }}</a>
            </div>
        </div>
    </section>
    @include('storefront.partials.quick-add-script')
@endsection
