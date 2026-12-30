@php
    use App\Support\LocalTime;
    use App\Models\ResellerDepositEntry;
    use App\Support\MoneyFormatter;

    $negative = (float) $record->amount < 0;
@endphp

<div class="zz-deposit-card">
    <div class="zz-deposit-card-top">
        <div class="zz-deposit-card-identity">
            <b>{{ $record->reseller?->business_name ?: ($record->reseller?->name ?: '—') }}</b>
            <span>{{ $record->reseller?->phone ?: '—' }}</span>
        </div>
        <b class="zz-deposit-card-amount {{ $negative ? 'is-negative' : 'is-positive' }}">{{ MoneyFormatter::screenCurrency((float) $record->amount) }}</b>
    </div>

    <div class="zz-deposit-card-meta">
        <span class="zz-deposit-card-chip">{{ __(ResellerDepositEntry::TYPES[$record->type] ?? $record->type) }}</span>
        <span class="zz-deposit-card-date">{{ $record->created_at ? LocalTime::dateTime($record->created_at) : '—' }}</span>
    </div>

    @if ($record->order?->order_number)
        <p class="zz-deposit-card-order">{{ __('Order') }} {{ $record->order->order_number }}</p>
    @endif

    @if (filled($record->note))
        <p class="zz-deposit-card-note">{{ \App\Support\SystemText::forScreen($record->note) }}</p>
    @endif

    <p class="zz-deposit-card-by">{{ $record->createdBy?->name ?: __('Automatic') }}</p>
</div>
