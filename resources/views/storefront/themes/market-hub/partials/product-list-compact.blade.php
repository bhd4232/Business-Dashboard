{{--
    Small product rows for the "Recently viewed" dropdown (WishlistController::cards(), ?view=compact): picture, name
    and price, each opening the product in this store.
    Variables: $products (Collection of App\Models\Product), $company.
--}}
@foreach ($products as $listedProduct)
    @php
        $listedName = $listedProduct->translated('name') ?: $listedProduct->name;
        $listedCompare = (float) ($listedProduct->price ?? 0);
        $listedPrice = (float) $listedProduct->selling_price;
    @endphp
    <a class="mh-mini-item" href="{{ \App\Support\StorefrontUrl::route('products.show', [$listedProduct->slug], null) }}" data-product-id="{{ $listedProduct->getKey() }}">
        <span class="mh-mini-thumb">
            @if ($listedProduct->image)
                <img src="{{ \App\Support\CompanyMedia::publicUrl($listedProduct->image, $company) }}" alt="" width="56" height="56" loading="lazy" decoding="async">
            @else
                <span aria-hidden="true">{{ mb_substr($listedName, 0, 1) }}</span>
            @endif
        </span>
        <span class="min-w-0">
            <span class="mh-mini-name">{{ $listedName }}</span>
            <span class="mh-mini-price {{ $listedCompare > $listedPrice && $listedPrice > 0 ? 'is-sale' : '' }}">{{ \App\Support\MoneyFormatter::currency($listedPrice) }}</span>
        </span>
    </a>
@endforeach
