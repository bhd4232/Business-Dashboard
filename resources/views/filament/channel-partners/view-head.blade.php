@php
    $partner = $getLivewire()->getRecord();
    $partnerId = $partner->partnerId();
    $statusTone = $partner->is_active ? 'ok' : 'plain';
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-partner-media">
        <x-filament::icon icon="heroicon-o-user-plus" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Channel Partner') }}</p>
        <h2>{{ $partner->name }}</h2>
        <p class="zz-pd-sub">{{ $partner->phone ?: '—' }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $statusTone }}">{{ $partner->is_active ? __('Active') : __('Inactive') }}</span>
            @if ($partnerId)
                <span class="zz-pd-chip">{{ $partnerId }}</span>
            @else
                <span class="zz-pd-chip zz-pd-chip-warn">{{ __('NID missing') }}</span>
            @endif
            <span class="zz-pd-chip">{{ \App\Support\BanglaDigits::numberFormat($partner->investors()->count()) }} {{ __('investors') }}</span>
        </div>
    </div>
</div>
