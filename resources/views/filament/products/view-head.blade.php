@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-head">
    <div @class(['zz-pd-media', 'is-missing-image' => ! $d['imageUrl']])>
        @if ($d['imageUrl'])
            <img
                src="{{ $d['imageUrl'] }}"
                alt="{{ $d['name'] }}"
                loading="lazy"
                decoding="async"
                onerror="this.style.display='none'; this.parentElement.classList.add('is-missing-image');"
            >
        @endif
        <span class="zz-pd-media-empty" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-photo" class="h-7 w-7" />
        </span>
    </div>

    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $d['category'] ?: __('Uncategorised') }}</p>
        <h2>{{ $d['name'] }}</h2>
        <p class="zz-pd-sub">
            {{ $d['sku'] }}
            @if ($d['brand']) · {{ $d['brand'] }} @endif
        </p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $d['isActive'] ? 'ok' : 'bad' }}">
                {{ $d['isActive'] ? __('Active') : __('Inactive') }}
            </span>
            <span class="zz-pd-chip zz-pd-chip-{{ $d['statusTone'] }}">{{ $d['status'] }}</span>
            @if ($d['isLowStock'])
                <span class="zz-pd-chip zz-pd-chip-warn">{{ __('Low stock') }}</span>
            @else
                <span class="zz-pd-chip zz-pd-chip-ok">{{ __('In stock') }}</span>
            @endif
            @if ($d['hasVariants'])
                <span class="zz-pd-chip">{{ __(':count variations', ['count' => \App\Support\BanglaDigits::localize((string) count($d['variants']))]) }}</span>
            @endif
        </div>
    </div>
</div>
