@php
    use App\Models\ResellerTeamApplication;
    use App\Support\BanglaDigits;
    use App\Support\Lang;
    use App\Support\LocalTime;

    $tone = match ($record->status) {
        ResellerTeamApplication::STATUS_APPROVED => 'ok',
        ResellerTeamApplication::STATUS_PENDING => 'warn',
        default => 'bad',
    };
@endphp

{{-- The same phone card as the withdrawal requests. --}}
<div class="zz-payout-card">
    <div class="zz-payout-card-top">
        <div class="zz-payout-card-identity">
            <b>{{ $record->reseller?->name ?: '—' }}</b>
            <span>{{ $record->reseller?->phone ?: '—' }}</span>
        </div>
    </div>

    <div class="zz-payout-card-meta">
        <span class="zz-payout-card-status zz-payout-card-status-{{ $tone }}">{{ Lang::map(ResellerTeamApplication::STATUSES)[$record->status] ?? $record->status }}</span>
        <span class="zz-payout-card-date">{{ LocalTime::dateTime($record->created_at) }}</span>
    </div>

    <p class="zz-payout-card-note">{{ __('Delivered orders') }}: {{ BanglaDigits::number($record->delivered_orders) }}</p>

    @if ($record->reseller?->referrer)
        <p class="zz-payout-card-note">{{ __('In the team of') }}: {{ $record->reseller->referrer->name }}</p>
    @endif

    @if ($record->reason)
        <p class="zz-payout-card-note">{{ __('Reason') }}: {{ $record->reason }}</p>
    @endif
</div>
