@php
    use App\Support\MoneyFormatter;

    $settlement = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Net profit') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $settlement->net_profit, 'BDT') }}</b>
        <small>{{ __('After direct costs') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Investor pool') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $settlement->investor_pool_amount, 'BDT') }}</b>
        <small>{{ \App\Support\MoneyFormatter::screenNumber($settlement->project?->investor_share_percent) }}% {{ __('of net profit') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Company net') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $settlement->company_net_amount, 'BDT') }}</b>
        <small>{{ __('Includes unallocated channel share') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Total direct cost') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $settlement->total_cost, 'BDT') }}</b>
        <small>{{ __('Landed + local') }}</small>
    </div>
</div>
