@php
    use App\Models\InvestmentProject;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->project_code }}</b>
            <span>{{ $record->name }}</span>
        </div>
        <span class="zz-pr-card-chip">{{ __(InvestmentProject::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>
    <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) ($record->investments_sum_amount ?? 0), 'BDT') }}</div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Start date') }} {{ $record->start_date?->localFormat('d M Y') ?: '—' }}</span>
        @if ($record->end_date)
            <span>{{ __('End date') }} {{ $record->end_date->localFormat('d M Y') }}</span>
        @endif
        <span>P{{ $record->sequence_in_group }}</span>
    </div>
</div>
