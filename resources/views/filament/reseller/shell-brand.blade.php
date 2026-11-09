{{-- The store's logo and name at the top of the large-screen sidebar (owner-approved design, 2026-11-06; ResellerPanelProvider::sidebarBrand()). --}}
<a href="{{ filament()->getHomeUrl() }}" class="rp-brand" data-reseller-brand>
    @if ($logo)
        <img src="{{ $logo }}" alt="" class="rp-brand-logo">
    @else
        <span class="rp-brand-logo rp-brand-initials" aria-hidden="true">{{ $initials }}</span>
    @endif
    <span class="rp-brand-name">{{ $name }}</span>
</a>
