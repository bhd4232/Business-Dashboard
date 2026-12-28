@php
    use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
    use App\Models\ProjectSettlement;
    use App\Support\MoneyFormatter;

    $settlement = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Settlement summary') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Project') }}</dt><dd>
                @if ($settlement->project)
                    <a href="{{ InvestmentProjectResource::getUrl('view', ['record' => $settlement->project]) }}">{{ $settlement->project->project_code }}</a>
                @else
                    —
                @endif
            </dd></div>
            <div><dt>{{ __('Amount decided') }}</dt><dd>{{ $settlement->isManualBasis() ? __('Profit entered by hand') : __('From the sales revenue') }}</dd></div>
            @if (! $settlement->isManualBasis())
                <div><dt>{{ __('Selling amount') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->total_revenue, 'BDT') }}</dd></div>
                <div><dt>{{ __('Gross Profit (Selling − Landed Cost)') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->total_revenue - $settlement->project->totalLandedCost(), 'BDT') }}</dd></div>
            @endif
            <div><dt>{{ __('Total landed cost') }}</dt><dd>{{ MoneyFormatter::screenCurrency($settlement->project->totalLandedCost(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Total local expense') }}</dt><dd>{{ MoneyFormatter::screenCurrency($settlement->project->totalLocalExpense(), 'BDT') }}</dd></div>
            <div><dt>{{ __('Total direct cost') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->total_cost, 'BDT') }}</dd></div>
            <div><dt>{{ __('Net profit') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->net_profit, 'BDT') }}</dd></div>
            <div><dt>{{ __('Outcome') }}</dt><dd>{{ __(ProjectSettlement::OUTCOMES[$settlement->outcome] ?? $settlement->outcome) }}</dd></div>
            @if ($settlement->outcome !== 'profit' && $settlement->loss_reason)
                <div><dt>{{ __('Loss reason') }}</dt><dd>{{ $settlement->loss_reason }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-chart-pie" class="zz-pd-hi" />
            {{ __('Distribution') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Investor pool') }} ({{ \App\Support\MoneyFormatter::screenNumber($settlement->project?->investor_share_percent) }}%)</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->investor_pool_amount, 'BDT') }}</dd></div>
            <div><dt>{{ __('Channel partner') }} ({{ \App\Support\MoneyFormatter::screenNumber($settlement->project?->channel_partner_share_percent) }}% {{ __('eligible share') }})</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->channel_partner_amount, 'BDT') }}</dd></div>
            <div><dt>{{ __('Company net') }}</dt><dd>{{ MoneyFormatter::screenCurrency((float) $settlement->company_net_amount, 'BDT') }}</dd></div>
            <div><dt>{{ __('Annualized investor return') }}</dt><dd>{{ $settlement->annualized_return_percent !== null ? \App\Support\MoneyFormatter::screenNumber($settlement->annualized_return_percent).'%' : '—' }}</dd></div>
            <div><dt>{{ __('Rate per lac') }}</dt><dd>{{ $settlement->rate_per_lac !== null ? MoneyFormatter::screenCurrency((float) $settlement->rate_per_lac, 'BDT') : '—' }}</dd></div>
            <div><dt>{{ __('Settled by') }}</dt><dd>{{ $settlement->settledBy?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Settled at') }}</dt><dd>{{ $settlement->settled_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) ?: '—' }}</dd></div>
        </dl>
    </section>
</div>
