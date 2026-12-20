{{--
    Market Hub banners (DESIGN.md §0 and §3 items 5, 6, 9; StorefrontThemeRegistry::BANNER_SPECS), drawn from the
    cards App\Support\MarketHubHome works out (company slides, a reseller's own banners merged in):
      'hero'    the large card (slide 1, plus the slides after the ninth as more slides with dots) and the side card
                (slide 2)
      'promos'  the promo row (slides 3-5: one wide + two)
      'wide'    the wide dark banner (slide 6)
      'brands'  "Popular brands" (slides 7-9) on a soft panel with previous / next tabs
    A missing slide leaves its card out; nothing is invented.

    Variables:
      $home   array from MarketHubHome::company() / ::reseller() (required).
      $parts  list (required): which of 'hero', 'promos', 'wide', 'brands' to draw here.
    Markers: [data-mh-hero], [data-mh-hero-slider], [data-mh-promos], [data-mh-wide-banner], [data-mh-brands],
             each card [data-mh-slide="1..9"].
--}}
@php
    $heroParts = collect($parts ?? []);
    $heroMain = collect($home['hero'] ?? [])->values();
    $heroSide = $home['side'] ?? null;
    $heroPromos = collect($home['promos'] ?? [])->values();
    $heroWide = $home['wide'] ?? null;
    $heroBrands = collect($home['brands'] ?? [])->values();
@endphp

@if ($heroParts->contains('hero') && ($heroMain->isNotEmpty() || $heroSide))
    <section class="mh-section mh-hero-section" aria-label="{{ __('Featured promotions') }}" data-mh-hero>
        <div class="mh-container">
            <div class="mh-hero" data-count="{{ ($heroMain->isNotEmpty() ? 1 : 0) + ($heroSide ? 1 : 0) }}">
                @if ($heroMain->isNotEmpty())
                    <div
                        class="mh-hero-slider"
                        data-mh-hero-slider
                        x-data="{
                            active: 0,
                            count: {{ $heroMain->count() }},
                            timer: null,
                            go(index) { this.active = (index + this.count) % this.count; },
                            start() {
                                if (this.count < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
                                this.timer = setInterval(() => this.go(this.active + 1), 6000);
                            },
                            stop() { clearInterval(this.timer); },
                        }"
                        x-init="start()"
                        @mouseenter="stop()"
                        @mouseleave="start()"
                        @focusin="stop()"
                    >
                        @foreach ($heroMain as $heroIndex => $heroCard)
                            <div class="mh-hero-slide" data-mh-hero-slide="{{ $heroIndex }}" @if ($heroIndex > 0) x-cloak hidden @endif x-show="active === {{ $heroIndex }}" :hidden="active !== {{ $heroIndex }}">
                                @include('storefront.themes.market-hub.partials.hero-card', [
                                    'mhCard' => $heroCard,
                                    'mhVariant' => 'main',
                                    'mhPosition' => $heroIndex === 0 ? 1 : 9 + $heroIndex,
                                    'mhEager' => $heroIndex === 0,
                                ])
                            </div>
                        @endforeach
                        @if ($heroMain->count() > 1)
                            <div class="mh-dots mh-hero-dots">
                                <button type="button" class="mh-dots-arrow" @click="go(active - 1)" aria-label="{{ __('Previous slide') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg></button>
                                @foreach ($heroMain as $heroIndex => $heroCard)
                                    <button type="button" class="mh-dot" :class="{ 'is-active': active === {{ $heroIndex }} }" @click="go({{ $heroIndex }})" aria-label="{{ __('Slide :number', ['number' => $heroIndex + 1]) }}" :aria-current="active === {{ $heroIndex }} ? 'true' : 'false'"></button>
                                @endforeach
                                <button type="button" class="mh-dots-arrow" @click="go(active + 1)" aria-label="{{ __('Next slide') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg></button>
                            </div>
                        @endif
                    </div>
                @endif
                @if ($heroSide)
                    @include('storefront.themes.market-hub.partials.hero-card', [
                        'mhCard' => $heroSide,
                        'mhVariant' => 'side',
                        'mhPosition' => 2,
                        'mhEager' => true,
                    ])
                @endif
            </div>
        </div>
    </section>
@endif

@if ($heroParts->contains('promos') && $heroPromos->isNotEmpty())
    <section class="mh-section mh-promos-section" aria-label="{{ __('Promotions') }}" data-mh-promos>
        <div class="mh-container">
            <div class="mh-promo-row" data-count="{{ $heroPromos->count() }}">
                @foreach ($heroPromos as $heroCard)
                    @include('storefront.themes.market-hub.partials.hero-card', [
                        'mhCard' => $heroCard,
                        'mhVariant' => 'promo',
                        'mhPosition' => $heroCard['position'],
                        'mhEager' => false,
                    ])
                @endforeach
            </div>
        </div>
    </section>
@endif

@if ($heroParts->contains('wide') && $heroWide)
    <section class="mh-section" aria-label="{{ __('Promotion') }}" data-mh-wide-banner>
        <div class="mh-container">
            @include('storefront.themes.market-hub.partials.hero-card', [
                'mhCard' => $heroWide,
                'mhVariant' => 'wide',
                'mhPosition' => 6,
                'mhEager' => false,
            ])
        </div>
    </section>
@endif

@if ($heroParts->contains('brands') && $heroBrands->isNotEmpty())
    <section
        class="mh-section"
        aria-labelledby="mh-brands-title"
        data-mh-brands
        x-data="{
            atStart: true,
            atEnd: false,
            update() {
                const track = this.$refs.track;
                this.atStart = track.scrollLeft <= 4;
                this.atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
            },
            go(direction) {
                const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                this.$refs.track.scrollBy({ left: direction * this.$refs.track.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
            },
        }"
        x-init="$nextTick(() => update())"
        @resize.window.debounce.150ms="update()"
    >
        <div class="mh-container">
            <div class="mh-panel mh-brands-panel">
                @include('storefront.themes.market-hub.partials.section-heading', [
                    'title' => __('Popular brands'),
                    'url' => $home['allUrl'],
                    'urlLabel' => null,
                    'id' => 'mh-brands-title',
                    'tag' => 'h2',
                    'aside' => null,
                ])
                <div class="mh-brands-track mh-scroll-x" x-ref="track" @scroll.debounce.60ms="update()" data-count="{{ $heroBrands->count() }}">
                    @foreach ($heroBrands as $heroCard)
                        @include('storefront.themes.market-hub.partials.hero-card', [
                            'mhCard' => $heroCard,
                            'mhVariant' => 'brand',
                            'mhPosition' => $heroCard['position'],
                            'mhEager' => false,
                        ])
                    @endforeach
                </div>
                <button type="button" class="mh-side-tab is-prev" @click="go(-1)" x-show="! atStart" x-cloak aria-label="{{ __('Previous') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg></button>
                <button type="button" class="mh-side-tab is-next" @click="go(1)" x-show="! atEnd" x-cloak aria-label="{{ __('Next') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg></button>
            </div>
        </div>
    </section>
@endif
