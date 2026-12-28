@php
    use App\Models\SupplierPayment;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-payment-card zz-supplier-payment-card">
    <div class="zz-payment-card-top">
        <div class="zz-payment-card-identity">
            <b>{{ $record->supplier?->name ?: '—' }}</b>
            <span>{{ $record->payment_number }}</span>
        </div>
        <b class="zz-payment-card-amount is-out">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</b>
    </div>

    <div class="zz-payment-card-meta">
        <span class="zz-payment-card-chip">{{ $record->account?->name ?: '—' }}</span>
        <span class="zz-payment-card-chip">{{ __(SupplierPayment::METHODS[$record->method] ?? $record->method) }}</span>
        <span>{{ \App\Support\LocalTime::date($record->payment_date, '—') }}</span>
    </div>

    @if ($record->for_supplier_account)
        <div class="zz-payment-card-reference">{{ __('Cash into the supplier account') }}</div>
    @endif

    @if ($record->reference)
        <div class="zz-payment-card-reference">{{ __('Reference') }} {{ $record->reference }}</div>
    @endif

    @if ($record->trashed())
        <div class="zz-payment-card-trash">{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($record->deleted_at) }}</div>
    @endif
</div>
