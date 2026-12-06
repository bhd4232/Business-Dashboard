@php
    use App\Models\CustomerPayment;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-payment-card">
    <div class="zz-payment-card-top">
        <div class="zz-payment-card-identity">
            <b>{{ $record->customer?->name ?: '—' }}</b>
            <span>{{ $record->payment_number }}</span>
        </div>
        <b class="zz-payment-card-amount">{{ MoneyFormatter::currency((float) $record->amount, 'BDT') }}</b>
    </div>

    <div class="zz-payment-card-meta">
        <span class="zz-payment-card-chip">{{ $record->account?->name ?: '—' }}</span>
        <span class="zz-payment-card-chip">{{ __(CustomerPayment::METHODS[$record->method] ?? $record->method) }}</span>
        <span>{{ $record->payment_date?->format('d M Y') ?: '—' }}</span>
    </div>

    @if ($record->reference)
        <div class="zz-payment-card-reference">{{ __('Reference') }} {{ $record->reference }}</div>
    @endif

    @if ($record->trashed())
        <div class="zz-payment-card-trash">{{ __('Moved to trash at') }} {{ $record->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
