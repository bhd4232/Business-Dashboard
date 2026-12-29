@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->channelPartner?->name ?: __('Channel partner') }}</b>
            <span>{{ __('Channel partner payout') }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ __(ucfirst((string) $record->payment_status)) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        @if ($record->paid_at)
            <span>{{ __('Paid') }} {{ $record->paid_at->localFormat('d M Y') }}</span>
        @endif
        @if ($record->payment_reference)
            <span>{{ $record->payment_reference }}</span>
        @endif
    </div>
</div>
