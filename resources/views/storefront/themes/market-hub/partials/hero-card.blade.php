{{--
    One Market Hub banner card, used by partials/hero.blade.php only.
    $mhCard (array from hero.blade.php), $mhVariant ('main' | 'side' | 'promo' | 'wide'), $mhPosition (1-6), $mhEager.
--}}
@php
    $cardClass = match ($mhVariant) {
        'main' => 'mh-hero-main',
        'side' => 'mh-hero-side',
        'wide' => 'mh-wide-banner',
        default => 'mh-promo',
    };
    $imageOnly = ! ($mhCard['eyebrow'] || $mhCard['heading'] || $mhCard['subheading']);
    $titleTag = in_array($mhVariant, ['main', 'side'], true) ? 'h2' : 'h3';
    $ctaClass = match ($mhVariant) {
        'main' => 'mh-btn mh-btn-primary',
        'promo' => $mhPosition === 4 ? 'mh-btn mh-btn-white' : 'mh-btn mh-btn-dark',
        default => 'mh-btn mh-btn-white',
    };
    $rootTag = $mhCard['link'] ? 'a' : 'div';
    $alt = $imageOnly ? ($mhCard['link'] ? __('Open banner promotion') : '') : '';
@endphp
<{{ $rootTag }}
    class="mh-banner {{ $cardClass }} {{ $imageOnly ? 'is-image-only' : '' }}"
    @if ($mhCard['link']) href="{{ $mhCard['link'] }}" @endif
    data-mh-slide="{{ $mhPosition }}"
>
    @if ($imageOnly)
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
    @else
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
            @if ($mhCard['cta'] && $mhCard['link'] && $mhVariant !== 'side' && $mhVariant !== 'wide')
                <span class="{{ $ctaClass }} mt-2 lg:mt-4" aria-hidden="true">{{ $mhCard['cta'] }}</span>
            @endif
        </div>
        @if ($mhCard['image'])
            <div class="mh-banner-media">
                <picture class="contents">
                    @if ($mhCard['mobile'])
                        <source media="(max-width: 767px)" srcset="{{ $mhCard['mobile'] }}">
                    @endif
                    <img
                        src="{{ $mhCard['image'] }}"
                        alt=""
                        width="1600"
                        height="850"
                        decoding="async"
                        @if ($mhEager && $mhPosition === 1) fetchpriority="high" loading="eager" @else loading="lazy" @endif
                    >
                </picture>
            </div>
        @endif
        @if ($mhCard['cta'] && $mhCard['link'] && in_array($mhVariant, ['side', 'wide'], true))
            <span class="{{ $ctaClass }} mh-banner-cta" aria-hidden="true">{{ $mhCard['cta'] }}</span>
        @endif
    @endif
</{{ $rootTag }}>
