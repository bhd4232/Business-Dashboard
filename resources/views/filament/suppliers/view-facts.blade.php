@php
    $d = \App\Filament\Resources\Suppliers\Support\SupplierViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Current balance') }}</span>
        <b>{{ $d['current'] }}</b>
        <small>{{ __('Invoice balance') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Opening balance') }}</span>
        <b>{{ $d['opening'] }}</b>
        <small>{{ __('Starting point') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Purchases') }}</span>
        <b>{{ number_format($d['purchases']) }}</b>
        <small>{{ __('All time') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Supplier account') }}</span>
        <b>{{ $d['accountBalance'] ?: '—' }}</b>
        <small>{{ $d['hasAccount'] ? __('Still gets from us') : __('No goods received yet') }}</small>
    </div>
</div>
