@php
    use App\Support\LocalTime;
    use App\Models\ResellerPayoutRequest;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        ResellerPayoutRequest::STATUS_PAID => 'ok',
        ResellerPayoutRequest::STATUS_APPROVED => 'info',
        ResellerPayoutRequest::STATUS_REQUESTED => 'warn',
        default => 'bad',
    };
@endphp

<div class="zz-payout-card">
    <div class="zz-payout-card-top">
        <div class="zz-payout-card-identity">
            <b>{{ $record->reseller?->business_name ?: ($record->reseller?->name ?: '—') }}</b>
            <span>{{ $record->reseller?->phone ?: '—' }}</span>
        </div>
        <b class="zz-payout-card-amount">{{ MoneyFormatter::screenCurrency((float) $record->amount) }}</b>
    </div>

    <div class="zz-payout-card-meta">
        <span class="zz-payout-card-status zz-payout-card-status-{{ $tone }}">{{ __(ResellerPayoutRequest::STATUSES[$record->status] ?? $record->status) }}</span>
        <span class="zz-payout-card-chip">{{ __(ResellerPayoutRequest::METHODS[$record->method] ?? $record->method) }}</span>
        <span class="zz-payout-card-date">{{ $record->created_at ? LocalTime::dateTime($record->created_at) : '—' }}</span>
    </div>

    <p class="zz-payout-card-account">{{ $record->account_details }}</p>

    @if ($record->payment_reference)
        <p class="zz-payout-card-note">{{ __('Reference') }}: {{ $record->payment_reference }}</p>
    @endif

    @if ($record->admin_note)
        <p class="zz-payout-card-note">{{ $record->admin_note }}</p>
    @endif
</div>
