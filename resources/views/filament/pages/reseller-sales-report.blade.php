@php($totals = $this->totals())

<x-filament-panels::page>
    <div class="zz-rsr-kpis">
        <div class="zz-rsr-kpi">
            <span>{{ __('Resellers with orders') }}</span>
            <b>{{ \App\Support\BanglaDigits::numberFormat($totals['resellers']) }}</b>
        </div>
        <div class="zz-rsr-kpi">
            <span>{{ __('Orders') }}</span>
            <b>{{ \App\Support\BanglaDigits::numberFormat($totals['orders']) }}</b>
            <small>{{ __(':cancelled cancelled, :returned returned', ['cancelled' => \App\Support\BanglaDigits::numberFormat($totals['cancelled']), 'returned' => \App\Support\BanglaDigits::numberFormat($totals['returned'])]) }}</small>
        </div>
        <div class="zz-rsr-kpi">
            <span>{{ __('Sales') }}</span>
            <b>{{ $this->money($totals['sales']) }}</b>
            <small>{{ __('Reseller cost') }}: {{ $this->money($totals['cost']) }}</small>
        </div>
        <div class="zz-rsr-kpi">
            <span>{{ __('Reseller profit') }}</span>
            <b>{{ $this->money($totals['profit']) }}</b>
            <small>{{ __('Payable') }}: {{ $this->money($totals['payable']) }} · {{ __('Pending delivery') }}: {{ $this->money($totals['pending']) }} · {{ __('Paid out') }}: {{ $this->money($totals['paid_out']) }}</small>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
