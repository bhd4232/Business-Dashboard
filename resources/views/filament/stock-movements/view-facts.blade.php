@php
    $movement = $getLivewire()->getRecord();
    $impact = (int) $movement->signed_quantity;
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Stock impact') }}</span>
        <b class="zz-movement-impact {{ $impact < 0 ? 'is-out' : 'is-in' }}">{{ sprintf('%+d', $impact) }}</b>
        <small>{{ __('Quantity') }}: {{ $movement->quantity }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Warehouse') }}</span>
        <b>{{ $movement->warehouse?->name ?: '—' }}</b>
        <small>{{ __('Stock location') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Type') }}</span>
        <b>{{ __($movement::TYPES[$movement->type] ?? (string) $movement->type) }}</b>
        <small>{{ __('Movement') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Created') }}</span>
        <b>{{ $movement->created_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $movement->created_at?->format('H:i') ?: '—' }}</small>
    </div>
</div>
