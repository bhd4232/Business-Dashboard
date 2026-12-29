@php
    use App\Support\MoneyFormatter;

    $receipt = $record;
    $lines = trans_choice(':count line|:count lines', $receipt->items->count(), ['count' => \App\Support\BanglaDigits::numberFormat($receipt->items->count())]);
@endphp

<div class="zz-receipt-card">
    <div class="zz-receipt-card-top">
        <div class="zz-receipt-card-identity">
            <b>{{ $receipt->receipt_number }}</b>
            <span>{{ \App\Support\LocalTime::date($receipt->received_on) }} · {{ $lines }}</span>
        </div>
        @if ($receipt->is_opening)
            <span class="zz-receipt-card-status zz-receipt-card-status-warn">{{ __('Opening') }}</span>
        @endif
    </div>

    <div class="zz-receipt-card-party">
        <span>{{ $receipt->supplier?->name ?: '—' }}</span>
        @if ($receipt->reference)
            <span>· {{ $receipt->reference }}</span>
        @endif
    </div>

    <div class="zz-receipt-card-meta">
        <span class="zz-receipt-card-chip">{{ __('Pieces') }} {{ \App\Support\BanglaDigits::numberFormat($receipt->totalPieces()) }}</span>
        @if (! $receipt->books_stock)
            <span class="zz-receipt-card-chip">{{ __('Stock not booked') }}</span>
        @endif
    </div>

    <div class="zz-receipt-card-money">
        <b>{{ MoneyFormatter::screenCurrency($receipt->totalValue(), 'BDT') }}</b>
        <span>{{ __('Goods received') }}</span>
    </div>
</div>
