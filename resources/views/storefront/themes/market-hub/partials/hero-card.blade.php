{{--
    One Market Hub banner card (DESIGN.md §0 decision 11 and §3; the Figma "Home 3" frame). The picture always fills
    the card (cover; contain with "fit to frame") and the slide's text sits on top of it:
      main   (slide 1 and the extra hero slides)  dark card, text on the left: eyebrow, light 40px heading,
                                                  small caps line, purple "Shop now" pill
      side   (slide 2)                            brand gradient card, centred: bold heading, line, white pill below
      promo  (slides 3-5)                         text on the left; slide 3 dark text and a dark pill, slides 4-5
                                                  white text and a white pill; "From" + the linked product's price
      brand  (slides 7-9, "Popular brands")       like promo; slide 7 dark text, slides 8-9 white text
      wide   (slide 6)                            eyebrow big on the left with the line and the price under it, the
                                                  linked product's name and the heading on the right, white pill
    Variables: $mhCard (array from App\Support\MarketHubHome::slideCards()), $mhVariant, $mhPosition (1-9), $mhEager.
    Marker: [data-mh-slide="{position}"].
--}}
@php
    $cardClass = match ($mhVariant) {
        'main' => 'mh-hero-main',
        'side' => 'mh-hero-side',
        'wide' => 'mh-wide-banner',
        'brand' => 'mh-promo mh-brand-card',
        default => 'mh-promo',
    };
    $hasText = (bool) ($mhCard['eyebrow'] || $mhCard['heading'] || $mhCard['subheading']);
    $isLight = in_array($mhVariant, ['promo', 'brand'], true) && in_array($mhPosition, [3, 7], true);
    $titleTag = in_array($mhVariant, ['main', 'side'], true) ? 'h2' : 'h3';
    $ctaClass = match (true) {
        $mhVariant === 'main' => 'mh-btn mh-btn-primary',
        $isLight => 'mh-btn mh-btn-dark',
        default => 'mh-btn mh-btn-white',
    };
    $rootTag = $mhCard['link'] ? 'a' : 'div';
    $price = filled($mhCard['price'] ?? null) ? \App\Support\MoneyFormatter::currency((float) $mhCard['price']) : null;
    $alt = $hasText ? '' : ($mhCard['heading'] ?? ($mhCard['link'] ? __('Open banner promotion') : ''));
@endphp
<{{ $rootTag }}
    class="mh-banner {{ $cardClass }} {{ $hasText ? '' : 'is-image-only' }} {{ $isLight ? 'is-light' : 'is-dark' }}"
    @if ($mhCard['link']) href="{{ $mhCard['link'] }}" @endif
    data-mh-slide="{{ $mhPosition }}"
>
    @if ($mhCard['image'])
        <picture class="mh-banner-fill">
            @if ($mhCard['mobile'])
                <source media="(max-width: 767px)" srcset="{{ $mhCard['mobile'] }}">
            @endif
            <img
                src="{{ $mhCard['image'] }}"
                alt="{{ $alt }}"
                width="1600"
                height="850"
                decoding="async"
                @if ($mhCard['fit']) style="object-fit: contain;" @endif
                @if ($mhEager && $mhPosition === 1) fetchpriority="high" loading="eager" @else loading="lazy" @endif
            >
        </picture>
    @endif

    @if ($hasText && $mhVariant === 'wide')
        <div class="mh-wide-left">
            @if ($mhCard['eyebrow'])
                <span class="mh-wide-eyebrow">{{ $mhCard['eyebrow'] }}</span>
            @endif
            @if ($mhCard['subheading'])
                <span class="mh-wide-line">{{ $mhCard['subheading'] }}</span>
            @endif
            @if ($price)
                <span class="mh-wide-price">{{ __('From :price', ['price' => $price]) }}</span>
            @endif
        </div>
        <div class="mh-wide-right">
            <div class="min-w-0">
                @if ($mhCard['product'])
                    <span class="mh-wide-product">{{ $mhCard['product'] }}</span>
                @endif
                @if ($mhCard['heading'])
                    <h3 class="mh-wide-title">{{ $mhCard['heading'] }}</h3>
                @endif
            </div>
            @if ($mhCard['cta'] && $mhCard['link'])
                <span class="{{ $ctaClass }} mh-wide-cta" aria-hidden="true">{{ $mhCard['cta'] }}</span>
            @endif
        </div>
    @elseif ($hasText)
        <div class="mh-banner-copy">
            @if ($mhCard['eyebrow'])
                <span class="mh-banner-eyebrow">{{ $mhCard['eyebrow'] }}</span>
            @endif
            @if ($mhCard['heading'])
                <{{ $titleTag }} class="mh-banner-title">{{ $mhCard['heading'] }}</{{ $titleTag }}>
            @endif
            @if ($mhCard['subheading'])
                <p class="mh-banner-text">{{ $mhCard['subheading'] }}</p>
            @endif
            @if ($price && $mhVariant !== 'main')
                <p class="mh-banner-price"><span>{{ __('From') }}</span> <strong>{{ $price }}</strong></p>
            @endif
            @if ($mhCard['cta'] && $mhCard['link'])
                <span class="{{ $ctaClass }} mh-banner-cta" aria-hidden="true">{{ $mhCard['cta'] }}</span>
            @endif
        </div>
    @endif
</{{ $rootTag }}>
