@php
    use App\Support\MoneyFormatter;

    $receipt = $record;
    $lines = trans_choice(':count line|:count lines', $receipt->items->count(), ['count' => $receipt->items->count()]);
@endphp

<div class="zz-receipt-card">
    <div class="zz-receipt-card-top">
        <div class="zz-receipt-card-identity">
            <b>{{ $receipt->receipt_number }}</b>
            <span>{{ $receipt->received_on?->format('d M Y') }} · {{ $lines }}</span>
        </div>
        <span class="zz-receipt-card-status {{ $receipt->is_opening ? 'zz-receipt-card-status-warn' : 'zz-receipt-card-status-ok' }}">
            {{ $receipt->is_opening ? __('Opening') : __('Received') }}
        </span>
    </div>

    <div class="zz-receipt-card-party">
        <span>{{ $receipt->supplier?->name ?: '—' }}</span>
        @if ($receipt->reference)
            <span>· {{ $receipt->reference }}</span>
        @endif
    </div>

    <div class="zz-receipt-card-meta">
        <span class="zz-receipt-card-chip">{{ __('Pieces') }} {{ number_format($receipt->totalPieces()) }}</span>
        @if (! $receipt->books_stock)
            <span class="zz-receipt-card-chip">{{ __('Stock not booked') }}</span>
        @endif
    </div>

    <div class="zz-receipt-card-money">
        <b>{{ MoneyFormatter::currency($receipt->totalValue(), 'BDT') }}</b>
        <span>{{ __('Goods received') }}</span>
    </div>
</div>
