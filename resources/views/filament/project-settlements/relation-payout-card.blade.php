@php
    use App\Models\InvestorCycleElection;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->investor?->name ?: __('Investor') }}</b>
            <span>{{ $record->recipient_name ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ __(ucfirst((string) $record->payment_status)) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $record->total_payout, 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Profit share') }} {{ MoneyFormatter::screenCurrency((float) $record->profit_share_amount, 'BDT') }}</span>
        @if ($record->paid_at)
            <span>{{ __('Paid') }} {{ $record->paid_at->localFormat('d M Y') }}</span>
        @endif
        @if ($record->cycleElection?->election)
            <span>{{ __(InvestorCycleElection::ELECTIONS[$record->cycleElection->election] ?? $record->cycleElection->election) }}</span>
            <span>{{ __('To send') }} {{ MoneyFormatter::screenCurrency($record->amountToSend(), 'BDT') }}</span>
        @endif
    </div>
</div>
