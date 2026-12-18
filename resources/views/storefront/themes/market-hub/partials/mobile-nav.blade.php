{{-- Market Hub bottom navigation on phones: the same four destinations as storefront/partials/layout/mobile-nav. --}}
<nav class="storefront-mobile-nav mh-mobile-nav fixed inset-x-0 bottom-0 z-40 grid grid-cols-4 backdrop-blur sm:hidden" style="padding-bottom: env(safe-area-inset-bottom);" aria-label="{{ __('Mobile navigation') }}" data-mh-mobile-nav>
    <a class="mh-mobile-nav-item" href="{{ $homeUrl }}" @if ($isHomeCurrent) aria-current="page" @endif>
        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
        {{ __('Home') }}
    </a>
    <a class="mh-mobile-nav-item" href="{{ $productsUrl }}" @if ($isCatalogCurrent) aria-current="page" @endif>
        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/></svg>
        {{ __('Catalog') }}
    </a>
    <a class="mh-mobile-nav-item" href="{{ $cartUrl }}" @if ($isCartCurrent) aria-current="page" @endif>
        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z"/></svg>
        @if ($cartCount > 0)
            <span class="mh-count">{{ $cartCount }}</span>
        @endif
        {{ __('Cart') }}
    </a>
    <a class="mh-mobile-nav-item" href="{{ $mobileAccountUrl }}" @if ($isAccountCurrent) aria-current="page" @endif>
        @if ($authCustomer)
            <span class="grid h-6 w-6 place-items-center rounded-full bg-[var(--storefront-brand)] text-[10px] font-semibold text-[var(--storefront-brand-contrast)]" aria-hidden="true">{{ mb_strtoupper(mb_substr($authCustomer->name, 0, 1)) }}</span>
        @elseif (! $accountsEnabled)
            <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 4.5A6.75 6.75 0 1 0 18 11.25M15.75 3v4.5h4.5M14.25 14.25l4.5 4.5"/></svg>
        @else
            <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
        @endif
        {{ $accountsEnabled ? __('Account') : __('Track') }}
    </a>
</nav>
