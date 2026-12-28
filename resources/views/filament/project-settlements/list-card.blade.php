@php
    use App\Models\ProjectSettlement;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        'confirmed', 'paid_out' => 'ok',
        'draft' => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-settlement-card">
    <div class="zz-settlement-card-top">
        <div class="zz-settlement-card-identity">
            <b>{{ $record->project?->name ?: __('Project settlement') }}</b>
            <span>{{ $record->project?->project_code ?: '—' }} · {{ $record->settled_at?->localFormat('d M Y') ?: __('Not settled') }}</span>
        </div>
        <span class="zz-settlement-card-status zz-settlement-card-status-{{ $tone }}">{{ __(ProjectSettlement::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>

    <div class="zz-settlement-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) $record->net_profit, 'BDT') }}</b>
        <span>{{ __('Net profit') }} · {{ $record->isManualBasis() ? __('Profit entered by hand') : __('From sales revenue') }}</span>
    </div>

    <div class="zz-settlement-card-meta">
        <span class="zz-settlement-card-chip">{{ __('Investor pool') }} {{ MoneyFormatter::screenCurrency((float) $record->investor_pool_amount, 'BDT') }}</span>
        <span class="zz-settlement-card-chip">{{ __('Company net') }} {{ MoneyFormatter::screenCurrency((float) $record->company_net_amount, 'BDT') }}</span>
        <span class="zz-settlement-card-chip">{{ __(ProjectSettlement::OUTCOMES[$record->outcome] ?? $record->outcome) }}</span>
    </div>
</div>
