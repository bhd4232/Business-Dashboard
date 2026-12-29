{{-- One link tab of the admin bottom bar (admin-bottom-navigation.blade.php). --}}
<a
    href="{{ $tab['url'] }}"
    wire:navigate
    @class([
        'zz-bottom-tab',
        'is-active' => $active,
    ])
    @if ($active) aria-current="page" @endif
    data-bottom-nav="{{ $key }}"
>
    <span class="zz-bottom-tab-icon">
        <x-filament::icon :icon="$tab['icon']" class="h-6 w-6" />
        @if (filled($tab['badge'] ?? null))<span class="zz-bottom-tab-badge">{{ \App\Support\BanglaDigits::localize((string) $tab['badge']) }}</span>@endif
    </span>
    <span class="zz-bottom-tab-label">{{ $tab['label'] }}</span>
</a>
