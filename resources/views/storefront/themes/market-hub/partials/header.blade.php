{{--
    Market Hub header (DESIGN.md §3 items 1-3): announcement bar, header (brand, search with a category select,
    hotline, account, cart), nav row (menu, order tracking, BN/EN switch) and the mobile menu.
    Rendered inside themes/market-hub/layout.blade.php, so every variable prepared there ($homeUrl, $productsUrl,
    $cartUrl, $trackUrl, $headerMenu, $navCategories, $authCustomer, $brandName, $mhHotline, ...) is available.
    The mobile menu keeps the layout's hooks: [data-mobile-menu-toggle], [data-mobile-menu],
    [data-mobile-menu-icon-open|close], and the account menu keeps [data-theme-toggle].
--}}
@if ($mhAnnouncement)
    <div class="mh-announcement" data-mh-announcement>
        <div class="mh-container mh-announcement-inner">
            @if ($mhAnnouncementLabel)
                <span class="mh-announcement-label">{{ $mhAnnouncementLabel }}</span>
            @endif
            <p class="min-w-0 truncate">{{ $mhAnnouncement }}</p>
            @if ($mhAnnouncementLink)
                <a class="mh-announcement-link" href="{{ $mhAnnouncementLink['url'] }}">{{ $mhAnnouncementLink['label'] }}</a>
            @endif
        </div>
    </div>
@endif

<header class="storefront-header mh-header" data-mh-header>
    <div class="mh-container">
        <div class="mh-header-main">
            <button
                type="button"
                data-mobile-menu-toggle
                data-open-label="{{ __('Open menu') }}"
                data-close-label="{{ __('Close menu') }}"
                class="mh-header-action -ml-2 lg:hidden"
                aria-label="{{ __('Open menu') }}"
                aria-expanded="false"
                aria-controls="storefront-mobile-menu"
            >
                <svg data-mobile-menu-icon-open class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5"/></svg>
                <svg data-mobile-menu-icon-close class="hidden h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>

            <a class="mh-brand shrink" href="{{ $homeUrl }}" data-mh-brand>
                @if ($brandLogoUrl)
                    <img class="h-9 w-auto max-w-[160px] shrink-0 object-contain sm:max-w-[200px] lg:h-11 {{ $brandLogoDarkUrl ? 'dark:hidden' : '' }}" src="{{ $brandLogoUrl }}" alt="{{ $brandName }}" width="800" height="281">
                    @if ($brandLogoDarkUrl)
                        <img class="hidden h-9 w-auto max-w-[160px] shrink-0 object-contain sm:max-w-[200px] lg:h-11 dark:block" src="{{ $brandLogoDarkUrl }}" alt="{{ $brandName }}" width="800" height="281">
                    @endif
                    <span class="sr-only">{{ $brandName }}</span>
                @else
                    <span class="mh-brand-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brandName, 0, 1)) }}</span>
                    <span class="min-w-0">
                        <span class="mh-brand-name">{{ $brandName }}</span>
                        @if ($mhTagline)
                            <span class="mh-brand-tagline hidden sm:block">{{ $mhTagline }}</span>
                        @endif
                    </span>
                @endif
            </a>

            <form class="mh-search hidden max-w-[460px] lg:flex" role="search" method="GET" action="{{ $productsUrl }}" data-mh-search data-mh-search-default="{{ $productsUrl }}">
                @if ($navCategories->isNotEmpty())
                    <label class="sr-only" for="mh-search-category">{{ __('Category') }}</label>
                    <select id="mh-search-category" class="mh-search-select" data-mh-search-category>
                        <option value="">{{ __('All categories') }}</option>
                        @foreach ($navCategories as $navCategory)
                            <option value="{{ $categoryUrl($navCategory) }}" @selected(($category ?? null)?->getKey() === $navCategory->getKey())>{{ $navCategory->translated('name') }}</option>
                        @endforeach
                    </select>
                @endif
                <label class="sr-only" for="mh-search-desktop">{{ __('Search products') }}</label>
                <input id="mh-search-desktop" class="mh-search-input" type="search" name="q" value="{{ $search ?? request('q') }}" placeholder="{{ __('Search products…') }}" autocomplete="off" enterkeyhint="search">
                <button class="mh-search-btn" type="submit" aria-label="{{ __('Search') }}">
                    <svg class="h-[18px] w-[18px]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.34-4.34M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                </button>
            </form>

            @if ($mhHotline)
                <a class="mh-hotline hidden xl:flex" href="{{ $mhHotlineHref }}" data-mh-hotline>
                    <span class="mh-hotline-icon" aria-hidden="true">
                        <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h1.5a2.25 2.25 0 0 0 2.25-2.25v-1.372a1 1 0 0 0-.804-.98l-4.204-.841a1 1 0 0 0-1.028.417l-.92 1.38a1 1 0 0 1-1.21.38 12.035 12.035 0 0 1-5.512-5.512 1 1 0 0 1 .38-1.21l1.38-.92a1 1 0 0 0 .417-1.028l-.84-4.204a1 1 0 0 0-.98-.804H4.5a2.25 2.25 0 0 0-2.25 2.25v.75Z"/></svg>
                    </span>
                    <span>
                        <span class="mh-hotline-label">{{ __('Hotline') }}</span>
                        <span class="mh-hotline-number">{{ $mhHotline }}</span>
                    </span>
                </a>
            @endif

            <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                @if ($mhHotline)
                    <a class="mh-header-action hidden sm:inline-grid xl:hidden" href="{{ $mhHotlineHref }}" aria-label="{{ __('Call support') }}" title="{{ __('Call support') }}">
                        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h1.5a2.25 2.25 0 0 0 2.25-2.25v-1.372a1 1 0 0 0-.804-.98l-4.204-.841a1 1 0 0 0-1.028.417l-.92 1.38a1 1 0 0 1-1.21.38 12.035 12.035 0 0 1-5.512-5.512 1 1 0 0 1 .38-1.21l1.38-.92a1 1 0 0 0 .417-1.028l-.84-4.204a1 1 0 0 0-.98-.804H4.5a2.25 2.25 0 0 0-2.25 2.25v.75Z"/></svg>
                    </a>
                @endif

                <div class="relative hidden sm:block" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button
                        type="button"
                        class="mh-header-action"
                        @click="open = ! open"
                        :aria-expanded="open.toString()"
                        aria-expanded="false"
                        aria-controls="mh-account-menu"
                        aria-label="{{ $authCustomer ? __('Account menu') : __('Account') }}"
                    >
                        @if ($authCustomer)
                            <span class="grid h-8 w-8 place-items-center rounded-full bg-[var(--storefront-brand)] text-xs font-semibold text-[var(--storefront-brand-contrast)]" aria-hidden="true">{{ mb_strtoupper(mb_substr($authCustomer->name, 0, 1)) }}</span>
                        @else
                            <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        @endif
                    </button>
                    <div class="absolute right-0 top-full z-50 w-72 max-w-[calc(100vw-2rem)] pt-2" id="mh-account-menu" x-show="open" x-cloak x-transition>
                        <div class="mh-menu" role="menu">
                            @if (! $accountsEnabled)
                                <a class="mh-menu-item" href="{{ $trackUrl }}" role="menuitem" @click="open = false">{{ __('Track an order') }}</a>
                            @elseif ($authCustomer)
                                <div class="flex items-center gap-2.5 border-b border-[var(--mh-border)] px-2 pb-2 pt-1">
                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-[var(--storefront-brand)] text-sm font-semibold text-[var(--storefront-brand-contrast)]" aria-hidden="true">{{ mb_strtoupper(mb_substr($authCustomer->name, 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <div class="truncate text-sm font-semibold">{{ $authCustomer->name }}</div>
                                        <div class="truncate text-xs text-[var(--mh-muted)]">{{ $authCustomer->phone }}</div>
                                    </div>
                                </div>
                                <a class="mh-menu-item" href="{{ $accountUrl }}" role="menuitem" @if (request()->routeIs('storefront.account.index', 'storefront.preview.account.index')) aria-current="page" @endif @click="open = false">{{ __('Account overview') }}</a>
                                <a class="mh-menu-item" href="{{ $profileUrl }}" role="menuitem" @if (request()->routeIs('storefront.account.profile', 'storefront.preview.account.profile')) aria-current="page" @endif @click="open = false">{{ __('Profile settings') }}</a>
                                <a class="mh-menu-item" href="{{ $accountOrdersUrl }}" role="menuitem" @if (request()->routeIs('storefront.account.orders', 'storefront.preview.account.orders')) aria-current="page" @endif @click="open = false">{{ __('My orders') }}</a>
                                <a class="mh-menu-item" href="{{ $activityUrl }}" role="menuitem" @if (request()->routeIs('storefront.account.activity', 'storefront.preview.account.activity')) aria-current="page" @endif @click="open = false">{{ __('Account activity') }}</a>
                                <a class="mh-menu-item" href="{{ $trackUrl }}" role="menuitem" @click="open = false">{{ __('Track an order') }}</a>
                                @if ($setting->reseller_program_enabled ?? true)
                                    <a class="mh-menu-item" href="{{ in_array($authCustomer->reseller_status, [null, 'none'], true) ? $resellerUrl : ($resellerStatusUrl ?? $resellerUrl) }}" role="menuitem" @click="open = false">
                                        {{ in_array($authCustomer->reseller_status, [null, 'none'], true) ? __('Become a reseller') : __('Reseller status') }}
                                    </a>
                                @endif
                                <form class="mt-1 border-t border-[var(--mh-border)] pt-1" method="POST" action="{{ $logoutUrl }}">
                                    @csrf
                                    <button class="mh-menu-item text-red-600 dark:text-red-400" type="submit" role="menuitem">{{ __('Log out') }}</button>
                                </form>
                            @else
                                <a class="mh-menu-item font-semibold" href="{{ $loginUrl }}" role="menuitem" @click="open = false">{{ __('Log in') }}</a>
                                <a class="mh-menu-item" href="{{ $registerUrl }}" role="menuitem" @click="open = false">{{ __('Create account') }}</a>
                                <a class="mh-menu-item" href="{{ $trackUrl }}" role="menuitem" @click="open = false">{{ __('Track an order') }}</a>
                            @endif
                            <div class="my-1 border-t border-[var(--mh-border)]"></div>
                            <button
                                type="button"
                                data-theme-toggle
                                data-light-label="{{ __('Switch to light mode') }}"
                                data-dark-label="{{ __('Switch to dark mode') }}"
                                class="mh-menu-item"
                                aria-label="{{ __('Switch to dark mode') }}"
                                aria-pressed="false"
                            >
                                <svg data-theme-icon-light class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.36 6.36-1.42-1.42M7.05 7.05 5.64 5.64m12.72 0-1.42 1.42M7.05 16.95l-1.42 1.42M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/></svg>
                                <svg data-theme-icon-dark class="hidden h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                                <span data-theme-toggle-label>{{ __('Dark mode') }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                @if ($mhWishlistUrl)
                    <a class="mh-header-action" href="{{ $mhWishlistUrl }}" aria-label="{{ __('Wishlist') }}" title="{{ __('Wishlist') }}" data-mh-wishlist-link>
                        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/></svg>
                        <span class="mh-count is-soft" data-mh-wish-count hidden>0</span>
                    </a>
                @endif

                <a class="mh-header-action" href="{{ $cartUrl }}" aria-label="{{ __('Cart') }}: {{ $cartCount }}" data-mh-cart @if ($isCartCurrent) aria-current="page" @endif>
                    <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>
                    @if ($cartCount > 0)
                        <span class="mh-count" data-cart-count>{{ $cartCount }}</span>
                    @endif
                </a>
            </div>
        </div>

        <div class="pb-3 lg:hidden">
            <form class="mh-search h-11" role="search" method="GET" action="{{ $productsUrl }}">
                <label class="sr-only" for="mh-search-mobile">{{ __('Search products') }}</label>
                <input id="mh-search-mobile" class="mh-search-input" type="search" name="q" value="{{ $search ?? request('q') }}" placeholder="{{ __('Search products…') }}" autocomplete="off" enterkeyhint="search">
                <button class="mh-search-btn h-9 w-9" type="submit" aria-label="{{ __('Search') }}">
                    <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.34-4.34M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                </button>
            </form>
        </div>
    </div>

    <nav class="mh-nav hidden lg:block" aria-label="{{ __('Storefront navigation') }}" data-mh-nav>
        <div class="mh-container">
            <div class="mh-nav-inner">
                <div class="mh-nav-links">
                    @if ($headerMenu->isNotEmpty())
                        @foreach ($headerMenu as $menuItem)
                            <a class="mh-nav-link" href="{{ $menuItem['url'] }}" @if ($isCurrentUrl($menuItem['url'])) aria-current="page" @endif @if ($menuItem['new_tab']) target="_blank" rel="noopener" @endif>
                                @if ($menuItem['icon'] ?? null)
                                    <span class="grid h-4 w-4 place-items-center text-[var(--storefront-brand)]">
                                        @include('storefront.partials.category-icon', ['icon' => $menuItem['icon'], 'iconClass' => 'h-4 w-4'])
                                    </span>
                                @endif
                                {{ $menuItem['label'] }}
                            </a>
                        @endforeach
                    @else
                        <a class="mh-nav-link" href="{{ $homeUrl }}" @if ($isHomeCurrent) aria-current="page" @endif>{{ __('Home') }}</a>
                        <a class="mh-nav-link" href="{{ $productsUrl }}" @if ($isCatalogCurrent) aria-current="page" @endif>{{ __('Shop all') }}</a>
                    @endif

                    @if ($navCategories->isNotEmpty())
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                            <button type="button" class="mh-nav-link" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="mh-category-menu">
                                {{ __('Categories') }}
                                <svg class="h-4 w-4 transition" :class="open ? 'rotate-180' : ''" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div class="absolute left-0 top-full z-50 w-[min(90vw,640px)] pt-1" id="mh-category-menu" x-show="open" x-cloak x-transition>
                                <div class="mh-menu grid grid-cols-2 gap-1 sm:grid-cols-3">
                                    @foreach ($navCategories as $navCategory)
                                        <a class="mh-menu-item" href="{{ $categoryUrl($navCategory) }}" @if ($isCurrentUrl($categoryUrl($navCategory))) aria-current="page" @endif @click="open = false">{{ $navCategory->translated('name') }}</a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-6 xl:gap-8">
                    @if ($mhSellUrl)
                        <a class="mh-nav-link" href="{{ $mhSellUrl }}" data-mh-sell>
                            <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M3.5 4.5A1.5 1.5 0 0 1 5 3h14a1.5 1.5 0 0 1 1.5 1.5L21.6 9a2.6 2.6 0 0 1-1.1 2.2V19.5A1.5 1.5 0 0 1 19 21H5a1.5 1.5 0 0 1-1.5-1.5v-8.3A2.6 2.6 0 0 1 2.4 9L3.5 4.5ZM9 15v4.5h6V15H9Z"/></svg>
                            {{ __('Sell on :name', ['name' => $company->name]) }}
                        </a>
                    @endif
                    <a class="mh-nav-link" href="{{ $trackUrl }}" @if ($isCurrentUrl($trackUrl)) aria-current="page" @endif>
                        <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M8 7V6a4 4 0 1 1 8 0v1h2.2a1 1 0 0 1 1 .92l.9 12A1 1 0 0 1 19.1 21H4.9a1 1 0 0 1-1-1.08l.9-12A1 1 0 0 1 5.8 7H8Zm2 0h4V6a2 2 0 1 0-4 0v1Z"/></svg>
                        {{ __('Order tracking') }}
                    </a>
                    @if ($mhCardsUrl)
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false" data-mh-recent>
                            <button type="button" class="mh-nav-link" @click="open = ! open; if (open) { $el.closest('[data-mh-recent]').dispatchEvent(new CustomEvent('mh-recent-open')) }" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="mh-recent-menu">
                                {{ __('Recently viewed') }}
                                <svg class="h-4 w-4 transition" :class="open ? 'rotate-180' : ''" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div class="absolute right-0 top-full z-50 w-80 pt-1" id="mh-recent-menu" x-show="open" x-cloak x-transition>
                                <div class="mh-menu">
                                    <div class="flex flex-col" data-mh-recent-list></div>
                                    <p class="px-3 py-4 text-sm text-[var(--mh-muted)]" data-mh-recent-empty hidden>{{ __('No recently viewed products yet.') }}</p>
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="relative flex items-center gap-6 border-l border-[var(--mh-border)] pl-6" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false" data-mh-lang>
                        <button type="button" class="mh-nav-link" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="mh-lang-menu" aria-label="{{ __('Language') }}: {{ $mhLocaleNames[$mhCurrentLocale] }}">
                            {!! $mhFlags[$mhCurrentLocale] !!}
                            {{ $mhLocales[$mhCurrentLocale] }}
                            <svg class="h-4 w-4 transition" :class="open ? 'rotate-180' : ''" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div class="absolute right-0 top-full z-50 w-44 pt-1" id="mh-lang-menu" x-show="open" x-cloak x-transition>
                            <div class="mh-menu">
                                @foreach ($mhLocales as $locale => $localeLabel)
                                    <a class="mh-menu-item" href="{{ $mhLocaleUrl($locale) }}" hreflang="{{ $locale }}" lang="{{ $locale }}" @if ($mhCurrentLocale === $locale) aria-current="true" @endif>{!! $mhFlags[$locale] !!} {{ $mhLocaleNames[$locale] }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div id="storefront-mobile-menu" data-mobile-menu class="mh-mobile-menu hidden lg:hidden" hidden>
        <nav class="mh-container flex flex-col gap-1 py-3" aria-label="{{ __('Mobile menu') }}">
            @if ($headerMenu->isNotEmpty())
                @foreach ($headerMenu as $menuItem)
                    <a class="mh-menu-item min-h-11" href="{{ $menuItem['url'] }}" @if ($isCurrentUrl($menuItem['url'])) aria-current="page" @endif @if ($menuItem['new_tab']) target="_blank" rel="noopener" @endif>
                        @if ($menuItem['icon'] ?? null)
                            <span class="grid h-4 w-4 place-items-center text-[var(--storefront-brand)]">
                                @include('storefront.partials.category-icon', ['icon' => $menuItem['icon'], 'iconClass' => 'h-4 w-4'])
                            </span>
                        @endif
                        {{ $menuItem['label'] }}
                    </a>
                @endforeach
            @else
                <a class="mh-menu-item min-h-11" href="{{ $productsUrl }}" @if ($isCatalogCurrent) aria-current="page" @endif>{{ __('Shop all') }}</a>
            @endif
            <a class="mh-menu-item min-h-11" href="{{ $trackUrl }}" @if ($isCurrentUrl($trackUrl)) aria-current="page" @endif>{{ __('Order tracking') }}</a>
            @if ($accountsEnabled)
                <a class="mh-menu-item min-h-11" href="{{ $mobileAccountUrl }}" @if ($isAccountCurrent) aria-current="page" @endif>
                    {{ $authCustomer ? __('My account') : __('Log in / Register') }}
                </a>
            @endif
            @if ($mhHotline)
                <a class="mh-menu-item min-h-11" href="{{ $mhHotlineHref }}">{{ __('Hotline') }}: {{ $mhHotline }}</a>
            @endif
            @if ($navCategories->isNotEmpty())
                <div class="mt-2 border-t border-[var(--mh-border)] pt-2">
                    <div class="px-2.5 pb-1 text-xs font-semibold uppercase tracking-wider text-[var(--mh-muted)]">{{ __('Categories') }}</div>
                    <div class="grid grid-cols-2 gap-1">
                        @foreach ($navCategories as $navCategory)
                            <a class="mh-menu-item" href="{{ $categoryUrl($navCategory) }}" @if ($isCurrentUrl($categoryUrl($navCategory))) aria-current="page" @endif>{{ $navCategory->translated('name') }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($mhWishlistUrl)
                <a class="mh-menu-item min-h-11" href="{{ $mhWishlistUrl }}">{{ __('Wishlist') }}</a>
            @endif
            @if ($mhSellUrl)
                <a class="mh-menu-item min-h-11" href="{{ $mhSellUrl }}">{{ __('Sell on :name', ['name' => $company->name]) }}</a>
            @endif
            @if ($mhLocales !== [])
                <div class="mt-2 flex items-center justify-between border-t border-[var(--mh-border)] px-2.5 pt-3">
                    <span class="text-sm text-[var(--mh-muted)]">{{ __('Language') }}</span>
                    <div class="mh-lang" role="group" aria-label="{{ __('Language') }}">
                        @foreach ($mhLocales as $locale => $localeLabel)
                            <a href="{{ $mhLocaleUrl($locale) }}" hreflang="{{ $locale }}" lang="{{ $locale }}" @if (app()->getLocale() === $locale) aria-current="true" @endif>{{ $localeLabel }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
        </nav>
    </div>
</header>
