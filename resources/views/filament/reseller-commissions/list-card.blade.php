@php
    use App\Support\LocalTime;
    use App\Support\BanglaDigits;
    use App\Models\ResellerCommission;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        ResellerCommission::STATUS_PAYABLE => 'ok',
        ResellerCommission::STATUS_PENDING => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-commission-card">
    <div class="zz-commission-card-top">
        <div class="zz-commission-card-identity">
            <b>{{ $record->order?->order_number ?: '—' }}</b>
            <span>{{ $record->reseller?->business_name ?: ($record->reseller?->name ?: '—') }}</span>
        </div>
        <span class="zz-commission-card-status zz-commission-card-status-{{ $tone }}">{{ __(ResellerCommission::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>

    <div class="zz-commission-card-metrics">
        <div>
            <span>{{ __('Sales') }}</span>
            <b>{{ MoneyFormatter::screenCurrency((float) $record->sales_amount) }}</b>
        </div>
        <div>
            <span>{{ __('Reseller profit') }}</span>
            <b>{{ MoneyFormatter::screenCurrency((float) $record->amount) }}</b>
        </div>
    </div>

    <div class="zz-commission-card-meta">
        @if ($record->payable_at)
            <span>{{ __('Payable since') }} {{ LocalTime::date($record->payable_at) }}</span>
        @endif
        <span>{{ BanglaDigits::localize((string) $record->created_at?->diffForHumans()) }}</span>
    </div>
</div>
