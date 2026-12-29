@php
    use App\Support\MoneyFormatter;

    $project = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Target') }}</span>
        <b>{{ (float) $project->target_amount > 0 ? MoneyFormatter::screenCurrency((float) $project->target_amount, 'BDT') : '—' }}</b>
        <small>{{ __('Fundraising target') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Invested') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($project->totalInvested(), 'BDT') }}</b>
        <small>{{ __('Investor capital') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Capital base') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($project->totalCapitalBase(), 'BDT') }}</b>
        <small>{{ __('Investor + company') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Direct cost') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($project->totalCostItems(), 'BDT') }}</b>
        <small>{{ __('Landed + local') }}</small>
    </div>
</div>
