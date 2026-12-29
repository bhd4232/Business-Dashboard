@php
    use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
    use App\Models\Investment;
    use App\Support\MoneyFormatter;

    $investment = $record;
    $cheque = $investment->securityInstruments->first()?->cheque_number;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $investment->investor?->name ?: __('Investment') }}</b>
            <span>{{ $investment->investor?->channelPartner?->name ?: __('Direct') }}@if ($investment->co_investor_id) · {{ __('Joint with :name', ['name' => $investment->coInvestor?->name]) }}@endif</span>
        </div>
        <span class="zz-pr-card-chip">{{ InvestmentRecordResource::statusLabel($investment->status) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $investment->amount, 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        <span>{{ __(Investment::PAYMENT_METHODS[$investment->payment_method] ?? $investment->payment_method) }}</span>
        <span>{{ $investment->invested_at?->localFormat('d M Y') ?: '—' }}</span>
        @if ($cheque)
            <span>{{ __('Cheque') }} {{ $cheque }}</span>
        @endif
        @if ($investment->security_instruments_count > 0)
            <span>{{ __('Security') }} {{ \App\Support\BanglaDigits::numberFormat($investment->security_instruments_count) }}</span>
        @endif
    </div>
</div>
