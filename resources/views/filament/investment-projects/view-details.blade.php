@php
    use App\Models\InvestmentProject;
    use App\Support\MoneyFormatter;

    $project = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-briefcase" class="zz-pd-hi" />
            {{ __('Project details') }}
        </h3>
        <dl class="zz-pd-kv">
            @if ($project->isGrouped())
                <div><dt>{{ __('Group') }}</dt><dd>{{ $project->group->name }} · P{{ $project->sequence_in_group }}</dd></div>
            @endif
            <div><dt>{{ __('Deal reference') }}</dt><dd>{{ $project->deal_reference ?: '—' }}</dd></div>
            <div><dt>{{ __('Duration') }}</dt><dd>{{ __(InvestmentProject::DURATIONS[$project->duration_type] ?? $project->duration_type) }}{{ $project->trade_cycle_days ? ' · '.\App\Support\BanglaDigits::numberFormat($project->trade_cycle_days).' '.__('days') : '' }}</dd></div>
            <div><dt>{{ __('Start date') }}</dt><dd>{{ $project->start_date?->localFormat('d M Y') ?: '—' }}</dd></div>
            <div><dt>{{ __('End date') }}</dt><dd>{{ $project->end_date?->localFormat('d M Y') ?: '—' }}</dd></div>
            <div><dt>{{ __('Investment window') }}</dt><dd>{{ $project->investmentWindowLabel() ?: '—' }}</dd></div>
            <div><dt>{{ __('Receiving fund source') }}</dt><dd>{{ $project->receivingFundSource?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Payout fund source') }}</dt><dd>{{ $project->payoutFundSource?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Profit split') }}</dt><dd>{{ \App\Support\MoneyFormatter::screenNumber($project->investor_share_percent) }}% / {{ \App\Support\MoneyFormatter::screenNumber($project->channel_partner_share_percent) }}% / {{ \App\Support\MoneyFormatter::screenNumber($project->company_share_percent) }}%</dd></div>
        </dl>
        <h3 class="zz-pd-h zz-project-note-heading">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Description') }}
        </h3>
        @if ($project->description)
            <p class="zz-pv-notetext">{{ $project->description }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No description.') }}</p>
        @endif
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-banknotes" class="zz-pd-hi" />
            {{ __('Money and direct costs') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Target amount') }}</dt><dd>{{ (float) $project->target_amount > 0 ? MoneyFormatter::screenCurrency((float) $project->target_amount, 'BDT') : '—' }}</dd></div>
            <div><dt>{{ __('Total invested') }}</dt><dd>{{ MoneyFormatter::screenCurrency($project->totalInvested(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Company contribution') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $project->company_contribution_amount, 'BDT') }}</dd></div>
            @if ($project->company_contribution_note)
                <div><dt>{{ __('Contribution note') }}</dt><dd>{{ $project->company_contribution_note }}</dd></div>
            @endif
            <div><dt>{{ __('Capital base') }}</dt><dd>{{ MoneyFormatter::screenCurrency($project->totalCapitalBase(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Total landed cost') }}</dt><dd>{{ MoneyFormatter::screenCurrency($project->totalLandedCost(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Total local expense') }}</dt><dd>{{ MoneyFormatter::screenCurrency($project->totalLocalExpense(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Total direct cost') }}</dt><dd>{{ MoneyFormatter::screenCurrency($project->totalCostItems(), 'BDT') }}</dd></div>
        </dl>
    </section>
</div>
