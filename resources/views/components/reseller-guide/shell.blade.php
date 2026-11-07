{{--
    The frame around a video-guide screen: the portal's real top bar and phone tab bar (same partials and classes the
    portal draws), with one page's markup between them. $active = the lit tab key. Example data only.
--}}
@props(['active' => 'dashboard', 'initials' => 'MS'])
<div class="fi-topbar-ctn">
    <nav aria-label="Topbar" class="fi-topbar">
        <button class="fi-icon-btn fi-size-md fi-topbar-open-sidebar-btn" type="button" aria-label="{{ __('Menu') }}">
            <svg class="fi-icon fi-size-lg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"></path></svg>
        </button>
        <div class="fi-topbar-end">
            @include('filament.reseller.language-toggle')
            @include('filament.reseller.deposit-badge', ['balance' => 0, 'currency' => $currency ?? 'BDT'])
            <div class="fi-dropdown fi-user-menu"><div class="fi-dropdown-trigger"><button type="button" class="fi-user-menu-trigger" aria-label="{{ __('User menu') }}"><img alt="" class="fi-avatar fi-circular fi-size-md fi-user-avatar" src="https://ui-avatars.com/api/?name={{ urlencode($initials) }}&format=svg&color=FFFFFF&background=%2309090b"></button></div></div>
        </div>
    </nav>
</div>
<div class="fi-layout">
    <div class="fi-main-ctn" style="opacity: 1">
        <main class="fi-main fi-width-7xl">
            <div class="fi-page">
                {{ $slot }}
            </div>
        </main>
    </div>
</div>
@include('filament.reseller.bottom-nav', ['items' => \App\Providers\Filament\ResellerPanelProvider::bottomNavItems(), 'activeKey' => $active])
