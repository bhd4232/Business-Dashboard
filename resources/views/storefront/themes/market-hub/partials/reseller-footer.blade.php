{{--
    Footer columns of a reseller's store under Market Hub. Same data rules as storefront/partials/reseller-footer
    (owner requests 2026-11-07 and 2026-12-10): only the reseller's own details, never the company's; About us,
    Privacy policy and Contact us are the store's own pages; a reseller who has not filled the footer in gets inert
    contact placeholders (aria-disabled, not links). The data ($mhResellerAbout, $mhResellerWhatsapp,
    $mhResellerPhone, $mhResellerFacebook, $mhResellerSetUp) is prepared in partials/footer.blade.php.
--}}
@php
    $mhOwnPages = [
        __('About us') => \App\Support\StorefrontUrl::route('pages.show', [\App\Support\ResellerStorePages::slugFor(\App\Support\ResellerStorePages::ABOUT)]),
        __('Privacy policy') => \App\Support\StorefrontUrl::route('pages.show', [\App\Support\ResellerStorePages::slugFor(\App\Support\ResellerStorePages::PRIVACY)]),
        __('Contact us') => \App\Support\StorefrontUrl::route('contact'),
    ];
@endphp

<div class="mh-footer-grid">
    <div data-mh-footer-brand>
        <div class="mh-footer-brand-name">{{ $brandName }}</div>
        @if ($mhResellerAbout !== '')
            <p class="mt-3 max-w-sm text-[0.9375rem] leading-6 text-[var(--mh-muted)]">{!! nl2br(e($mhResellerAbout)) !!}</p>
        @else
            <p class="mt-3 max-w-sm text-[0.9375rem] leading-6 text-[var(--mh-muted)]">{{ __('Quality products, delivered to your door.') }}</p>
        @endif
        @if ($mhResellerPhone !== '')
            <div class="mh-footer-label">{{ __('Hotline') }}</div>
            <a class="mh-footer-hotline" href="tel:{{ preg_replace('/[^\d+]/', '', $mhResellerPhone) }}">{{ $mhResellerPhone }}</a>
        @endif
        @if ($mhResellerFacebook !== '')
            <div class="mt-6 flex gap-2.5">
                <a class="mh-social" href="{{ $mhResellerFacebook }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('Facebook') }}">
                    @include('storefront.partials.social-icon', ['platform' => 'facebook'])
                </a>
            </div>
        @endif
    </div>

    <div>
        <div class="mh-footer-col-title">{{ __('Shop') }}</div>
        <div class="mh-footer-links">
            <a href="{{ $productsUrl }}">{{ __('All products') }}</a>
            <a href="{{ $cartUrl }}">{{ __('Cart') }}</a>
            <a href="{{ $trackUrl }}">{{ __('Order tracking') }}</a>
            @foreach ($mhOwnPages as $mhPageLabel => $mhPageUrl)
                <a href="{{ $mhPageUrl }}" data-reseller-footer-page>{{ $mhPageLabel }}</a>
            @endforeach
        </div>
    </div>

    <div>
        <div class="mh-footer-col-title">{{ __('Contact') }}</div>
        @if ($mhResellerSetUp)
            <div class="mh-footer-links">
                @if ($mhResellerPhone !== '')
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $mhResellerPhone) }}">{{ $mhResellerPhone }}</a>
                @endif
                @if ($mhResellerFacebook !== '')
                    <a href="{{ $mhResellerFacebook }}" target="_blank" rel="noopener noreferrer">{{ __('Facebook') }}</a>
                @endif
                @if ($mhResellerWhatsapp !== '')
                    <a class="mh-btn mh-btn-primary mt-1" style="color: var(--mh-primary-contrast);" href="https://wa.me/{{ $mhResellerWhatsapp }}" target="_blank" rel="noopener noreferrer">{{ __('Chat on WhatsApp') }}</a>
                @endif
            </div>
        @else
            <div class="mh-footer-links">
                <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Phone') }}</span>
                <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Facebook') }}</span>
                <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Chat on WhatsApp') }}</span>
            </div>
        @endif
    </div>
</div>
