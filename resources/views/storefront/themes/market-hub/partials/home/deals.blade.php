{{--
    Market Hub home: the deals panel (DESIGN.md §3 item 7). A soft rounded panel with the title, a red countdown pill
    (only with a real end time), a product grid whose second card is large and spans two rows in the second column
    (when there are five or more products; as in the design), and a white "See all products (N)" pill that opens the catalog.
    Variables:
      $title         string, the panel title (admin carousel title or a translated label).
      $products      Collection of App\Models\Product; nothing is drawn when it is empty.
      $company       App\Models\Company.
      $previewSlug   ?string.
      $endsAt        ?Carbon, the store's Offer Countdown end (StorefrontSetting::hasActiveOffer()); null = no countdown.
      $offerTitle    ?string, the Offer Countdown title shown in the pill.
      $productCount  ?int, every product a visitor can buy (the button's number); no number without it.
      $allUrl        string, the catalog URL.
    Markers: [data-mh-deals], [data-mh-countdown], [data-mh-home-deals-all].
--}}
@php
    $dealProducts = collect($products ?? [])->values();
    $dealHasFeatured = $dealProducts->count() >= 5;
    $dealEndsAt = $endsAt ?? null;
    $dealLeft = $dealEndsAt ? max(0, (int) now()->diffInSeconds($dealEndsAt, false)) : 0;
    $dealParts = [
        'd' => intdiv($dealLeft, 86400),
        'h' => intdiv($dealLeft % 86400, 3600),
        'm' => intdiv($dealLeft % 3600, 60),
        's' => $dealLeft % 60,
    ];
@endphp

@if ($dealProducts->isNotEmpty())
    <section class="mh-section" aria-labelledby="mh-home-deals-title" data-mh-deals>
        <div class="mh-container">
            <div class="mh-panel mh-home-deals">
                <div class="mh-home-deals-head">
                    <h2 class="mh-section-title" id="mh-home-deals-title">{{ $title }}</h2>

                    @if ($dealEndsAt && $dealLeft > 0)
                        <div
                            class="mh-countdown mh-home-deals-countdown"
                            role="timer"
                            data-mh-countdown
                            data-ends-at="{{ $dealEndsAt->toIso8601String() }}"
                            x-data="{
                                endsAt: new Date(@js($dealEndsAt->toIso8601String())).getTime(),
                                left: @js($dealParts),
                                done: false,
                                init() {
                                    this.tick();
                                    const timer = setInterval(() => { this.tick(); if (this.done) { clearInterval(timer); } }, 1000);
                                },
                                pad(value) { return String(value).padStart(2, '0'); },
                                tick() {
                                    const diff = Math.max(0, this.endsAt - Date.now());
                                    this.done = diff <= 0;
                                    this.left = {
                                        d: Math.floor(diff / 86400000),
                                        h: Math.floor((diff / 3600000) % 24),
                                        m: Math.floor((diff / 60000) % 60),
                                        s: Math.floor((diff / 1000) % 60),
                                    };
                                },
                            }"
                            x-show="! done"
                        >
                            <span class="mh-home-countdown-label">{{ __(':title ends in', ['title' => $offerTitle ?: __('Offer')]) }}</span>
                            <span class="mh-home-countdown-time" aria-hidden="true">
                                <span><strong x-text="left.d">{{ $dealParts['d'] }}</strong> {{ __('Days') }}</span>
                                <span class="mh-home-countdown-sep">:</span>
                                <span><strong x-text="pad(left.h)">{{ str_pad((string) $dealParts['h'], 2, '0', STR_PAD_LEFT) }}</strong> {{ __('Hrs') }}</span>
                                <span class="mh-home-countdown-sep">:</span>
                                <span><strong x-text="pad(left.m)">{{ str_pad((string) $dealParts['m'], 2, '0', STR_PAD_LEFT) }}</strong> {{ __('Mins') }}</span>
                                <span class="mh-home-countdown-sep">:</span>
                                <span><strong x-text="pad(left.s)">{{ str_pad((string) $dealParts['s'], 2, '0', STR_PAD_LEFT) }}</strong> {{ __('Secs') }}</span>
                            </span>
                            <span class="sr-only">{{ __('Offer ends in') }} {{ $dealEndsAt->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE, false, 3) }}</span>
                        </div>
                    @endif
                </div>

                <ul class="mh-home-deals-grid {{ $dealHasFeatured ? 'has-featured' : '' }}" data-count="{{ $dealProducts->count() }}">
                    @foreach ($dealProducts as $dealIndex => $dealProduct)
                        <li class="min-w-0 {{ $dealHasFeatured && $dealIndex === 1 ? 'mh-home-deals-featured' : '' }}">
                            @include('storefront.themes.market-hub.partials.product-card', [
                                'product' => $dealProduct,
                                'company' => $company,
                                'previewSlug' => $previewSlug ?? null,
                                'badges' => [],
                                'featured' => $dealHasFeatured && $dealIndex === 1,
                                'showCategory' => false,
                                'imageLoading' => 'lazy',
                            ])
                        </li>
                    @endforeach
                </ul>

                <div class="mt-6 flex justify-center lg:mt-12">
                    <a class="mh-btn mh-btn-white mh-home-deals-all" href="{{ $allUrl }}" data-mh-home-deals-all>
                        {{ filled($productCount ?? null) && (int) $productCount > 0 ? __('See all products (:count)', ['count' => number_format((int) $productCount)]) : __('See all products') }}
                    </a>
                </div>
            </div>
        </div>
    </section>
@endif
