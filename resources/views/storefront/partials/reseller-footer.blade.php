{{--
    The footer of a reseller's own store (owner request 2026-11-07). It carries only the reseller's own details, never
    the company's. About us, Privacy policy and Contact us are the store's own pages (owner request 2026-12-10): they
    open on this store and show the reseller's own company details. A reseller who has not filled the footer in yet
    gets inert contact placeholders (`aria-disabled`, not anchors), so no visitor is sent anywhere by a footer nobody
    set up.
    $storeReseller = the reseller, $brandName = their store name.
--}}
@php
    $about = trim((string) $storeReseller->reseller_about);
    $whatsapp = preg_replace('/\D+/', '', (string) $storeReseller->reseller_whatsapp);
    $phone = trim((string) $storeReseller->reseller_phone);
    $facebook = trim((string) $storeReseller->reseller_facebook);
    $isSetUp = $about !== '' || $whatsapp !== '' || $phone !== '' || $facebook !== '';
    $ownPages = [
        __('About us') => \App\Support\StorefrontUrl::route('pages.show', [\App\Support\ResellerStorePages::slugFor(\App\Support\ResellerStorePages::ABOUT)]),
        __('Privacy policy') => \App\Support\StorefrontUrl::route('pages.show', [\App\Support\ResellerStorePages::slugFor(\App\Support\ResellerStorePages::PRIVACY)]),
        __('Contact us') => \App\Support\StorefrontUrl::route('contact'),
    ];
@endphp

<footer class="storefront-footer mb-16 mt-12 border-t border-gray-200 bg-gray-50 sm:mb-0 dark:border-white/10 dark:bg-white/[0.02]" data-reseller-footer="{{ $isSetUp ? 'own' : 'default' }}">
    <div class="mx-auto grid w-full max-w-7xl gap-7 px-4 py-8 sm:px-5 md:grid-cols-3 lg:px-6">
        <div>
            <div class="text-base font-semibold text-gray-900 dark:text-white">{{ $brandName }}</div>
            @if ($about !== '')
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{!! nl2br(e($about)) !!}</p>
            @else
                <p class="mt-3 text-sm text-gray-400 dark:text-gray-500">{{ __('Quality products, delivered to your door.') }}</p>
            @endif
        </div>

        <div>
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ __('Shop') }}</div>
            <div class="mt-3 flex flex-col items-start gap-1.5 text-sm text-gray-600 dark:text-gray-400">
                <a class="transition hover:text-[var(--storefront-brand)]" href="{{ $productsUrl }}">{{ __('All products') }}</a>
                <a class="transition hover:text-[var(--storefront-brand)]" href="{{ $cartUrl }}">{{ __('Cart') }}</a>
                @foreach ($ownPages as $label => $url)
                    <a class="transition hover:text-[var(--storefront-brand)]" href="{{ $url }}" data-reseller-footer-page>{{ $label }}</a>
                @endforeach
            </div>
        </div>

        <div>
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ __('Contact') }}</div>
            @if ($isSetUp)
                <div class="mt-3 flex flex-col items-start gap-1.5 text-sm text-gray-600 dark:text-gray-400">
                    @if ($phone !== '')
                        <a class="transition hover:text-[var(--storefront-brand)]" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>
                    @endif
                    @if ($facebook !== '')
                        <a class="transition hover:text-[var(--storefront-brand)]" href="{{ $facebook }}" target="_blank" rel="noopener noreferrer">{{ __('Facebook') }}</a>
                    @endif
                    @if ($whatsapp !== '')
                        <a class="mt-1 inline-flex rounded-lg bg-[var(--storefront-brand)] px-4 py-2 text-sm font-medium text-[var(--storefront-brand-contrast)]" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener noreferrer">{{ __('Chat on WhatsApp') }}</a>
                    @endif
                </div>
            @else
                <div class="mt-3 flex flex-col items-start gap-1.5 text-sm text-gray-400 dark:text-gray-500">
                    <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Phone') }}</span>
                    <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Facebook') }}</span>
                    <span class="cursor-default" aria-disabled="true" data-reseller-footer-placeholder>{{ __('Chat on WhatsApp') }}</span>
                </div>
            @endif
        </div>
    </div>
    <div class="border-t border-gray-200 py-4 text-center text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">&copy; {{ now()->year }} {{ $brandName }}</div>
</footer>
