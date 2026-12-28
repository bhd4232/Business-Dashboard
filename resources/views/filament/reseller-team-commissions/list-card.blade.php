@php
    use App\Models\ResellerCommission;
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;

    $tone = match ($record->state()) {
        ResellerCommission::STATUS_PAYABLE => 'ok',
        ResellerCommission::STATUS_PENDING => 'warn',
        default => 'bad',
    };
@endphp

{{-- The same phone card as the withdrawal requests. --}}
<div class="zz-payout-card">
    <div class="zz-payout-card-top">
        <div class="zz-payout-card-identity">
            <b>{{ $record->leader?->name ?: '—' }}</b>
            <span>{{ $record->order?->order_number ?: '—' }} · {{ $record->member?->name ?: __('Deleted') }}</span>
        </div>
        <b class="zz-payout-card-amount">{{ MoneyFormatter::screenCurrency((float) $record->amount) }}</b>
    </div>

    <div class="zz-payout-card-meta">
        <span class="zz-payout-card-status zz-payout-card-status-{{ $tone }}">{{ $record->stateLabel() }}</span>
        <span class="zz-payout-card-date">{{ LocalTime::dateTime($record->created_at) }}</span>
    </div>

    <p class="zz-payout-card-note">{{ __('Member paid') }}: {{ MoneyFormatter::screenCurrency((float) $record->company_amount + (float) $record->amount) }} · {{ __('Company gets') }}: {{ MoneyFormatter::screenCurrency((float) $record->company_amount) }}</p>

    @if ((float) $record->held_amount > 0)
        <p class="zz-payout-card-note">{{ __('On hold') }}: {{ MoneyFormatter::screenCurrency((float) $record->held_amount) }}</p>
    @endif
</div>
