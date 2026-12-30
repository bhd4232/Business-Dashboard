@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-reseller-rel-card">
    <div class="zz-reseller-rel-card-top">
        <div>
            <b>{{ $record->order_number }}</b>
            <small>{{ $record->customer_name ?: '—' }} · {{ $record->created_at ? \App\Support\LocalTime::date($record->created_at) : '—' }}</small>
        </div>
        <span class="zz-reseller-rel-status">{{ __(\App\Models\Order::STATUSES[$record->status] ?? (string) $record->status) }}</span>
    </div>
    <div class="zz-reseller-rel-card-meta">
        <span>{{ __('Total') }} {{ MoneyFormatter::screenCurrency((float) $record->total_amount, 'BDT') }}</span>
        @if ($record->delivery_status)
            <span>{{ __('Delivery') }}: {{ __(\App\Models\Order::DELIVERY_STATUSES[$record->delivery_status] ?? (string) $record->delivery_status) }}</span>
        @endif
    </div>
</div>
