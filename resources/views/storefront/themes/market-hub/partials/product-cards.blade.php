{{--
    Product cards as <li> items, for the wishlist page (WishlistController::cards(), GET /product-cards?ids=…).
    Variables: $products (Collection of App\Models\Product, ratings loaded), $company.
--}}
@foreach ($products as $listedProduct)
    <li class="min-w-0">
        @include('storefront.themes.market-hub.partials.product-card', [
            'product' => $listedProduct,
            'company' => $company,
            'previewSlug' => null,
            'badges' => [],
            'featured' => false,
            'showCategory' => false,
            'imageLoading' => 'lazy',
        ])
    </li>
@endforeach
