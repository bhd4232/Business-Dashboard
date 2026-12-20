{{--
    Market Hub home: featured product + product slider on a soft band (DESIGN.md §3 item 13). Left: the carousel's
    first product (category as the small line, name, price, large picture; the name and the picture open the product). Right: the carousel's title
    with previous / next arrows and a sideways row of three cards (two on phones).
    Variables:
      $title            string, the carousel title.
      $featuredProduct  App\Models\Product.
      $products         Collection of App\Models\Product for the slider (may be empty: then only the left side shows).
      $company          App\Models\Company.
      $previewSlug      ?string.
    Markers: [data-mh-featured-band], [data-mh-featured-product], [data-mh-featured-track].
--}}
@php
    $bandProduct = $featuredProduct;
    $bandProducts = collect($products ?? [])->values();
    $bandUrl = \App\Support\StorefrontUrl::route('products.show', [$bandProduct->slug], $previewSlug ?? null);
    $bandCompare = (float) ($bandProduct->price ?? 0);
    $bandPrice = (float) $bandProduct->selling_price;
    $bandOnSale = $bandCompare > 0 && $bandPrice > 0 && $bandPrice < $bandCompare;
    // As in the design, the first half of the name is bold and the rest light.
    $bandWords = preg_split('/\s+/u', trim((string) ($bandProduct->translated('name') ?: $bandProduct->name))) ?: [];
    $bandBold = implode(' ', array_slice($bandWords, 0, (int) ceil(count($bandWords) / 2)));
    $bandLight = implode(' ', array_slice($bandWords, (int) ceil(count($bandWords) / 2)));
@endphp

<section
    class="mh-section mh-home-feature-band"
    aria-labelledby="mh-featured-band-title"
    data-mh-featured-band
    x-data="{
        atStart: true,
        atEnd: false,
        update() {
            const track = this.$refs.track;
            if (! track) { return; }
            this.atStart = track.scrollLeft <= 4;
            this.atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
        },
        go(direction) {
            const track = this.$refs.track;
            if (! track) { return; }
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            track.scrollBy({ left: direction * track.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
        },
        init() { this.$nextTick(() => this.update()); },
    }"
    @resize.window.debounce.150ms="update()"
>
    <div class="mh-container">
        <div class="mh-home-feature-grid {{ $bandProducts->isEmpty() ? 'is-single' : '' }}">
            <article class="mh-home-feature-product" data-mh-featured-product data-product-id="{{ $bandProduct->getKey() }}">
                <div class="mh-home-feature-copy">
                    @if ($bandProduct->category)
                        <p class="mh-home-feature-eyebrow">{{ $bandProduct->category->translated('name') }}</p>
                    @endif
                    <p class="mh-home-feature-name"><a href="{{ $bandUrl }}"><strong>{{ $bandBold }}</strong>@if ($bandLight !== '') <span>{{ $bandLight }}</span>@endif</a></p>
                    <div class="mh-home-feature-price">
                        <span class="mh-home-feature-price-label">{{ $bandProduct->has_variants ? __('Starting at') : __('Price') }}</span>
                        <span class="mh-home-feature-price-now">{{ \App\Support\MoneyFormatter::currency($bandPrice) }}</span>
                        @if ($bandOnSale)
                            <span class="mh-price-old">{{ \App\Support\MoneyFormatter::currency($bandCompare) }}</span>
                        @endif
                    </div>
                </div>
                <a class="mh-home-feature-media" href="{{ $bandUrl }}" tabindex="-1" aria-hidden="true">
                    @if ($bandProduct->image)
                        <img src="{{ \App\Support\CompanyMedia::publicUrl($bandProduct->image, $company) }}" alt="" width="800" height="800" loading="lazy" decoding="async">
                    @else
                        <span class="mh-card-initial">{{ mb_substr($bandBold, 0, 1) }}</span>
                    @endif
                </a>
            </article>

            <div class="mh-home-feature-slider">
                <div class="mb-5 flex items-center justify-between gap-4 lg:mb-8">
                    <h2 class="mh-section-title" id="mh-featured-band-title">{{ $title }}</h2>
                    @if ($bandProducts->count() > 1)
                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button" class="mh-icon-btn" @click="go(-1)" :disabled="atStart" aria-label="{{ __('Previous products') }}"><svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg></button>
                            <button type="button" class="mh-icon-btn" @click="go(1)" :disabled="atEnd" aria-label="{{ __('Next products') }}"><svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg></button>
                        </div>
                    @endif
                </div>
                @if ($bandProducts->isNotEmpty())
                    <ul class="mh-home-feature-track mh-scroll-x pb-1" x-ref="track" data-mh-featured-track @scroll.debounce.60ms="update()">
                        @foreach ($bandProducts as $bandItem)
                            <li class="min-w-0">
                                @include('storefront.themes.market-hub.partials.product-card', [
                                    'product' => $bandItem,
                                    'company' => $company,
                                    'previewSlug' => $previewSlug ?? null,
                                    'badges' => [],
                                    'featured' => false,
                                    'showCategory' => false,
                                    'imageLoading' => 'lazy',
                                ])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</section>
