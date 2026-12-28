@php
    $d = \App\Filament\Resources\Resellers\Support\ResellerViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-head">
    <div @class(['zz-pd-media', 'is-missing-image' => ! $d['logo']])>
        @if ($d['logo'])
            <img src="{{ $d['logo'] }}" alt="{{ $d['business'] }}" loading="lazy">
        @else
            <span class="zz-pd-media-empty" aria-hidden="true">{{ $d['initial'] }}</span>
        @endif
    </div>

    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $d['business'] }}</p>
        <h2>{{ $d['name'] }}</h2>
        <p class="zz-pd-sub">{{ $d['phone'] ?: '—' }}@if ($d['email']) · {{ $d['email'] }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $d['statusTone'] }}">{{ __($d['status']) }}</span>
            @if ($d['level'])
                <span class="zz-pd-chip">{{ $d['level'] }}</span>
            @endif
            @if ($d['active'])
                <span class="zz-pd-chip zz-pd-chip-ok">{{ __('Active') }}</span>
            @else
                <span class="zz-pd-chip zz-pd-chip-bad">{{ __('Inactive') }}</span>
            @endif
            @if ($d['storeUrl'])
                <a class="zz-pd-chip" href="{{ $d['storeUrl'] }}" target="_blank" rel="noopener">{{ __('Open store') }} ↗</a>
            @endif
        </div>
    </div>
</div>
