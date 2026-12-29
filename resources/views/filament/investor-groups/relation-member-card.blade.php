@php
    use App\Models\Investment;
    use App\Models\InvestorGroupMember;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->investor?->name ?: __('Member') }}</b>
            <span>{{ $record->invested_at?->localFormat('d M Y') ?: '—' }}@if ($record->co_investor_id) · {{ __('Joint with :name', ['name' => $record->coInvestor?->name]) }}@endif</span>
        </div>
        <span class="zz-pr-card-chip">{{ __(InvestorGroupMember::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        <span>{{ __(Investment::PAYMENT_METHODS[$record->payment_method] ?? $record->payment_method) }}</span>
        <span>{{ __('Projects joined') }} {{ \App\Support\BanglaDigits::numberFormat($record->investments_count) }}</span>
        @if ($record->leaves_after_sequence)
            <span>{{ __('Left after project') }} P{{ $record->leaves_after_sequence }}</span>
        @endif
        @if ($record->maturity_date)
            <span>{{ __('Matures on') }} {{ $record->maturity_date->localFormat('d M Y') }}</span>
        @endif
    </div>
</div>
