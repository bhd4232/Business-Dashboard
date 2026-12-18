{{--
    Market Hub hero from the store's slides (DESIGN.md §3 items 5, 6, 9; StorefrontThemeRegistry::BANNER_SPECS).
      slide 1  -> the large dark hero card (2/3 width)
      slide 2  -> the brand-gradient side promo (1/3 width)
      slides 3-5 -> the promo row (one wide + two)
      slide 6  -> the wide dark banner
    A slide with an eyebrow / heading / subheading shows its text on the card and its picture whole beside it; a
    picture-only slide fills its card (cover, or contain when the slide has "fit to frame"). A missing slide simply
    leaves its card out; nothing is invented.

    Variables:
      $slides       Collection (required) of App\Models\StorefrontSlide (as HomeController passes them) or of arrays
                    with the same keys: image, image_mobile, eyebrow, heading, subheading, cta_label, cta_url,
                    product_id, fit_to_frame. An array may also give 'image_url' / 'image_mobile_url' (a ready URL,
                    e.g. a reseller's banner from resellerBannerUrl()) instead of a stored path.
      $company      App\Models\Company (required).
      $previewSlug  ?string, optional.
      $parts        list, optional (default all): which pieces to draw here, any of 'hero' (slides 1-2),
                    'promos' (slides 3-5), 'wide' (slide 6). Lets a page put the wide banner further down:
                    include once with ['hero', 'promos'] and again with ['wide'].
    Markers: [data-mh-hero], [data-mh-promos], [data-mh-wide-banner], each card [data-mh-slide="1..6"].
--}}
@php
    $heroParts = collect($parts ?? ['hero', 'promos', 'wide']);
    $heroSlides = collect($slides ?? [])->values();
    $heroProductIds = $heroSlides->map(fn ($slide) => data_get($slide, 'product_id'))->filter()->unique();
    $heroProductSlugs = $heroProductIds->isNotEmpty()
        ? \App\Models\Product::withoutGlobalScopes()->where('company_id', $company->getKey())->whereIn('id', $heroProductIds)->pluck('slug', 'id')
        : collect();
    $heroPreviewSlug = $previewSlug ?? null;
    $heroSlide = function ($slide) use ($company, $heroProductSlugs, $heroPreviewSlug): array {
        $image = data_get($slide, 'image_url') ?: (filled(data_get($slide, 'image')) ? \App\Support\CompanyMedia::publicUrl(data_get($slide, 'image'), $company) : null);
        $mobile = data_get($slide, 'image_mobile_url') ?: (filled(data_get($slide, 'image_mobile')) ? \App\Support\CompanyMedia::publicUrl(data_get($slide, 'image_mobile'), $company) : null);
        $productSlug = $heroProductSlugs->get(data_get($slide, 'product_id'));
        $link = filled(data_get($slide, 'cta_url'))
            ? data_get($slide, 'cta_url')
            : ($productSlug ? \App\Support\StorefrontUrl::route('products.show', [$productSlug], $heroPreviewSlug) : null);
        $text = fn (string $key): ?string => filled(data_get($slide, $key)) ? trim((string) data_get($slide, $key)) : null;

        return [
            'image' => $image ?: null,
            'mobile' => $mobile ?: null,
            'link' => $link,
            'eyebrow' => $text('eyebrow'),
            'heading' => $text('heading'),
            'subheading' => $text('subheading'),
            'cta' => $text('cta_label'),
            'fit' => (bool) data_get($slide, 'fit_to_frame'),
        ];
    };
    $heroCards = $heroSlides->take(6)->map($heroSlide)
        ->filter(fn (array $card): bool => $card['image'] || $card['heading'] || $card['subheading'])
        ->values();
    // Positions follow the slide order; a slide with neither picture nor text is skipped before counting.
    $heroTop = $heroCards->slice(0, 2)->values();
    $heroPromos = $heroCards->slice(2, 3)->values();
    $heroWide = $heroCards->get(5);
@endphp

@if ($heroParts->contains('hero') && $heroTop->isNotEmpty())
    <section class="mh-section mt-4 lg:mt-6" aria-label="{{ __('Featured promotions') }}" data-mh-hero>
        <div class="mh-container">
            <div class="mh-hero" data-count="{{ $heroTop->count() }}">
                @foreach ($heroTop as $heroIndex => $heroCard)
                    @include('storefront.themes.market-hub.partials.hero-card', [
                        'mhCard' => $heroCard,
                        'mhVariant' => $heroIndex === 0 ? 'main' : 'side',
                        'mhPosition' => $heroIndex + 1,
                        'mhEager' => true,
                    ])
                @endforeach
            </div>
        </div>
    </section>
@endif

@if ($heroParts->contains('promos') && $heroPromos->isNotEmpty())
    <section class="mh-section" aria-label="{{ __('Promotions') }}" data-mh-promos>
        <div class="mh-container">
            <div class="mh-promo-row" data-count="{{ $heroPromos->count() }}">
                @foreach ($heroPromos as $promoIndex => $heroCard)
                    @include('storefront.themes.market-hub.partials.hero-card', [
                        'mhCard' => $heroCard,
                        'mhVariant' => 'promo',
                        'mhPosition' => $promoIndex + 3,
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
