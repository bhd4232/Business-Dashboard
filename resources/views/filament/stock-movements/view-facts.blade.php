@php
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;

    $movement = $getLivewire()->getRecord();
    $impact = (int) $movement->signed_quantity;
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Stock impact') }}</span>
        <b class="zz-movement-impact {{ $impact < 0 ? 'is-out' : 'is-in' }}">{{ BanglaDigits::localize(sprintf('%+d', $impact)) }}</b>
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
        <b>{{ LocalTime::date($movement->created_at, '—') }}</b>
        <small>{{ LocalTime::time($movement->created_at, '—') }}</small>
    </div>
</div>
