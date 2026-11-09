{{-- The reseller's banner and welcome text above their product list (first page, no search or category only). --}}
@php
    $resellerBanner = $storeReseller?->resellerBannerUrl();
    $resellerWelcome = trim((string) $storeReseller?->reseller_welcome_text);
@endphp
@if ($storeReseller && ($resellerBanner || $resellerWelcome !== '') && ! ($category ?? null) && ($search ?? '') === '' && $products->currentPage() === 1)
    <section class="border-b border-gray-200 dark:border-white/10" data-reseller-banner>
        <div class="mx-auto w-full max-w-7xl px-4 py-4 sm:px-5 lg:px-6">
            @if ($resellerBanner)
                <img class="max-h-64 w-full rounded-xl object-cover" src="{{ $resellerBanner }}" alt="{{ $brandName }}" loading="eager">
            @endif
            @if ($resellerWelcome !== '')
                <p class="{{ $resellerBanner ? 'mt-3' : '' }} text-center text-base font-medium text-gray-700 dark:text-gray-200">{{ $resellerWelcome }}</p>
            @endif
        </div>
    </section>
@endif
