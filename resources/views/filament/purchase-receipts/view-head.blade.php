@php
    $receipt = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-receipt-media">
        <x-filament::icon icon="heroicon-o-inbox-arrow-down" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $receipt->supplier?->name ?: __('Supplier') }}</p>
        <h2>{{ $receipt->receipt_number }}</h2>
        <p class="zz-pd-sub">{{ $receipt->received_on?->format('d M Y') }}@if ($receipt->reference) · {{ $receipt->reference }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip {{ $receipt->is_opening ? 'zz-pd-chip-warn' : 'zz-pd-chip-ok' }}">{{ $receipt->is_opening ? __('Opening receipt') : __('Goods received') }}</span>
            <span class="zz-pd-chip">{{ __('Pieces') }} {{ number_format($receipt->totalPieces()) }}</span>
        </div>
    </div>
</div>
