{{--
    Market Hub product card (DESIGN.md §3 "Product card"). Same behaviour and data as storefront/partials/product-card:
    store-scoped URLs through StorefrontUrl (with $previewSlug), the selling price (reseller price inside a reseller
    store), the discount from the regular price, stock / pre-order state, MOQ, the quick-add form
    ([data-quick-add-form], quantity = MOQ) or the "choose options" link for products with variants.

    Variables:
      $product        App\Models\Product (required). Load 'category' only if $showCategory is used.
      $company        App\Models\Company (required, for image URLs).
      $previewSlug    ?string, optional (staff preview).
      $badges         list of extra badge keys, optional: 'new', 'best', 'top'. They are only shown when the page
                      passes them from real data (e.g. the product sits in a "New arrivals" / "Best sellers"
                      carousel); the card never guesses them. The sale badge ("15% OFF") and the stock badges
                      ("Out of stock" / "Pre-order") are worked out here.
      $featured       bool, optional: the large card that spans two rows in a deals grid (.mh-card-featured).
      $showCategory   bool, optional (default false): show the category name above the product name.
      $imageLoading   'lazy' (default) or 'eager' for cards above the fold.
    Wishlist: the heart ([data-mh-wish]) keeps the product in this browser's wishlist for this store
    (resources/js/storefront-market-hub.js); it never needs an account.
    Sold bar: shown when the page set mh_sold / mh_sold_total (App\Support\StorefrontSoldCounts, the deals panel).
    Ratings: shown only when the page loaded them, e.g.
      ->withAvg(['reviews as reviews_avg_rating' => fn ($q) => $q->approved()], 'rating')
      ->withCount(['reviews as reviews_count' => fn ($q) => $q->approved()])
    Without those attributes no stars are drawn (no fake reviews, and no query per card).
    Markers: <article data-mh-product-card data-product-id="…">.
--}}
@php
    $productUrl = \App\Support\StorefrontUrl::route('products.show', [$product->slug], $previewSlug ?? null);
    $cartAddUrl = \App\Support\StorefrontUrl::route('cart.add', [$product->slug], $previewSlug ?? null);
    $comparePrice = (float) ($product->price ?? 0);
    $sellingPrice = (float) $product->selling_price;
    $discountPercent = $comparePrice > 0 && $sellingPrice > 0 && $sellingPrice < $comparePrice
        ? (int) round((1 - ($sellingPrice / $comparePrice)) * 100)
        : 0;
    $outOfStock = $product->stock < 1;
    $moq = $product->effectiveMoq();
    $cardBadges = collect($badges ?? [])->intersect(['new', 'best', 'top'])->unique()->values();
    $ratingAverage = $product->getAttribute('reviews_avg_rating');
    $ratingCount = (int) $product->getAttribute('reviews_count');
    $showRating = $ratingAverage !== null && $ratingCount > 0;
    $ratingRounded = $showRating ? (int) round((float) $ratingAverage) : 0;
    $soldTotal = (int) $product->getAttribute('mh_sold_total');
    $soldCount = (int) $product->getAttribute('mh_sold');
    $productName = $product->translated('name') ?: $product->name;
@endphp

<article class="mh-card {{ ($featured ?? false) ? 'mh-card-featured' : '' }}" data-mh-product-card data-product-id="{{ $product->getKey() }}">
    <div class="mh-card-media">
        <a href="{{ $productUrl }}" class="block h-full w-full" tabindex="-1" aria-hidden="true">
            @if ($product->image)
                <img src="{{ \App\Support\CompanyMedia::publicUrl($product->image, $company) }}" alt="" width="800" height="800" loading="{{ $imageLoading ?? 'lazy' }}" decoding="async">
            @else
                <span class="mh-card-initial">{{ mb_substr($productName, 0, 1) }}</span>
            @endif
        </a>

        @if ($moq > 1)
            <div class="mh-card-top">
                <span class="mh-badge mh-badge-outline">{{ __('MOQ :qty :unit', ['qty' => $moq, 'unit' => $product->unit ?: 'pcs']) }}</span>
            </div>
        @endif

        <button type="button" class="mh-card-heart" data-mh-wish="{{ $product->getKey() }}" aria-pressed="false" aria-label="{{ __('Save :name to wishlist', ['name' => $productName]) }}" title="{{ __('Wishlist') }}">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35 10.55 20.03C5.4 15.36 2 12.27 2 8.5 2 5.41 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.08C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.41 22 8.5c0 3.77-3.4 6.86-8.55 11.53L12 21.35Z"/></svg>
        </button>

        @if ($product->has_variants)
            <a class="mh-card-add mh-card-add-btn" href="{{ $productUrl }}" title="{{ __('Choose options') }}" aria-label="{{ __('Choose options for :name', ['name' => $productName]) }}" data-choose-options>
                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h10m4 0h2M4 17h2m4 0h10M14 4v6M6 14v6"/></svg>
            </a>
        @else
            <form class="mh-card-add" method="POST" action="{{ $cartAddUrl }}" data-quick-add-form>
                @csrf
                <input type="hidden" name="quantity" value="{{ $moq }}">
                <button
                    class="mh-card-add-btn"
                    type="submit"
                    title="{{ __('Quick add to cart') }}"
                    aria-label="{{ __('Add :name to cart', ['name' => $productName]) }}"
                    data-pending-label="{{ __('Adding :name to cart', ['name' => $productName]) }}"
                    @disabled($outOfStock && ! $product->is_preorder)
                >
                    <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z"/></svg>
                </button>
            </form>
        @endif
    </div>

    <div class="mh-card-body">
        <div class="mh-card-badges">@if ($discountPercent > 0)<span class="mh-badge mh-badge-sale">{{ __(':percent% off', ['percent' => $discountPercent]) }}</span>@endif @foreach ($cardBadges as $cardBadge)<span class="mh-badge mh-badge-{{ $cardBadge }}">{{ match ($cardBadge) { 'new' => __('New'), 'best' => __('Best seller'), 'top' => __('Top rated') } }}</span>@endforeach @if ($outOfStock)<span class="mh-badge {{ $product->is_preorder ? 'mh-badge-preorder' : 'mh-badge-out' }}">{{ $product->is_preorder ? __('Pre-order') : __('Out of stock') }}</span>@endif</div>

        @if ($showCategory ?? false)
            <div class="mh-card-category">{{ $product->category?->translated('name') ?? __('Product') }}</div>
        @endif

        <h3 class="m-0">
            <a class="mh-card-title" href="{{ $productUrl }}">{{ $productName }}</a>
        </h3>

        @if ($showRating)
            <div class="flex items-center" data-mh-rating>
                <span class="mh-stars" role="img" aria-label="{{ __('Rated :rating out of 5', ['rating' => number_format((float) $ratingAverage, 1)]) }}">
                    @for ($star = 1; $star <= 5; $star++)
                        <svg class="{{ $star <= $ratingRounded ? '' : 'is-empty' }}" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.26 3.88a1 1 0 0 0 .95.69h4.08c.97 0 1.37 1.24.59 1.81l-3.3 2.4a1 1 0 0 0-.36 1.12l1.26 3.88c.3.92-.75 1.69-1.54 1.12l-3.3-2.4a1 1 0 0 0-1.18 0l-3.3 2.4c-.78.57-1.83-.2-1.53-1.12l1.26-3.88a1 1 0 0 0-.36-1.12l-3.3-2.4c-.78-.57-.38-1.81.59-1.81h4.08a1 1 0 0 0 .95-.69l1.26-3.88Z"/></svg>
                    @endfor
                </span>
                <span class="mh-stars-count">({{ $ratingCount }})</span>
            </div>
        @endif

        <div class="mh-card-foot">
            <div class="mh-price">
                <span class="mh-price-now {{ $discountPercent > 0 ? 'is-sale' : '' }}">{{ \App\Support\MoneyFormatter::currency($sellingPrice) }}</span>
                @if ($discountPercent > 0)
                    <span class="mh-price-old">{{ \App\Support\MoneyFormatter::currency($comparePrice) }}</span>
                @endif
            </div>
            @if ($product->stock > 0 && $product->stock <= 5)
                <span class="mh-card-stock">{{ __(':stock left', ['stock' => (int) $product->stock]) }}</span>
            @endif
        </div>

        @if ($soldTotal > 0)
            <div class="mh-sold" data-mh-sold>
                <span class="mh-sold-bar" aria-hidden="true"><span style="width: {{ min(100, max(2, (int) round($soldCount / $soldTotal * 100))) }}%"></span></span>
                <span class="mh-sold-text">{{ __('Sold: :sold / :total', ['sold' => number_format($soldCount), 'total' => number_format($soldTotal)]) }}</span>
            </div>
        @endif
    </div>
</article>

@if (! $product->has_variants)
    @include('storefront.partials.quick-add-script')
@endif
