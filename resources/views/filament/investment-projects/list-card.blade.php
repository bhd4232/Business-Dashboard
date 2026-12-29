@php
    use App\Models\InvestmentProject;
    use App\Support\MoneyFormatter;

    $target = (float) $record->target_amount;
    $invested = (float) ($record->investments_sum_amount ?? $record->totalInvested());
    $progress = $target > 0 ? round(($invested / $target) * 100, 1) : null;
    $tone = match ($record->status) {
        'open' => 'info',
        'running' => 'warn',
        'settled' => 'ok',
        default => 'plain',
    };
@endphp

<div class="zz-project-card">
    <div class="zz-project-card-top">
        <div class="zz-project-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->project_code }}</span>
        </div>
        <span class="zz-project-card-status zz-project-card-status-{{ $tone }}">{{ __(InvestmentProject::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>

    @if ($record->isGrouped())
        <div class="zz-project-card-party">{{ $record->group->name }} · P{{ $record->sequence_in_group }}</div>
    @endif

    @if ($record->deal_reference)
        <div class="zz-project-card-deal">{{ $record->deal_reference }}</div>
    @endif

    <div class="zz-project-card-meta">
        @if ($progress !== null)
            <span class="zz-project-card-chip">{{ __('Funding') }} {{ \App\Support\MoneyFormatter::screenNumber($progress) }}%</span>
            <span class="zz-project-card-chip">{{ MoneyFormatter::screenCurrency($invested, 'BDT') }} / {{ MoneyFormatter::screenCurrency($target, 'BDT') }}</span>
        @else
            <span class="zz-project-card-chip">{{ __('Invested') }} {{ MoneyFormatter::screenCurrency($invested, 'BDT') }}</span>
        @endif
        @if ($record->investmentWindowLabel())
            <span class="zz-project-card-chip {{ $record->isWithinInvestmentWindow() ? '' : 'is-warn' }}">{{ $record->investmentWindowLabel() }}</span>
        @endif
    </div>
</div>
