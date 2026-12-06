@php
    $receipt = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Total received (pcs)') }}</span>
        <b>{{ number_format($receipt->totalPieces()) }}</b>
        <small>{{ trans_choice(':count line|:count lines', $receipt->items->count(), ['count' => $receipt->items->count()]) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Total value') }}</span>
        <b>{{ \App\Support\MoneyFormatter::currency($receipt->totalValue(), 'BDT') }}</b>
        <small>{{ __('Goods received') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Received On') }}</span>
        <b>{{ $receipt->received_on?->format('d M Y') }}</b>
        <small>{{ $receipt->is_opening ? __('Opening receipt') : __('Goods received') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Add to stock') }}</span>
        <b>{{ $receipt->books_stock ? __('Yes') : __('No') }}</b>
        <small>{{ $receipt->books_stock ? __('Stock booked') : __('Stock not booked') }}</small>
    </div>
</div>
