@php
    $d = \App\Filament\Resources\Resellers\Support\ResellerViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Deposit') }}</span>
        <b>{{ $d['deposit'] }}</b>
        <small>{{ __('Reseller balance') }}</small>
    </div>
    <div class="zz-pd-fact {{ $d['commissionTone'] }}">
        <span>{{ __('Commission due') }}</span>
        <b>{{ $d['commissionDue'] }}</b>
        <small>{{ __('Payable') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Reseller sales this month') }}</span>
        <b>{{ $d['salesMonth'] }}</b>
        <small>{{ __('This month') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Store orders') }}</span>
        <b>{{ \App\Support\BanglaDigits::numberFormat($d['orders']) }}</b>
        <small>{{ __('All time') }}</small>
    </div>
</div>
