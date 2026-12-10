@php
    $booking = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('COD') }}</span>
        <b>{{ \App\Support\MoneyFormatter::currency((float) $booking->cod_amount, 'BDT') }}</b>
        <small>{{ __('Collect on delivery') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Delivery fee') }}</span>
        <b>{{ \App\Support\MoneyFormatter::currency((float) $booking->delivery_fee_charged, 'BDT') }}</b>
        <small>{{ __('Charged to customer') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Courier cost') }}</span>
        <b>{{ \App\Support\MoneyFormatter::currency((float) $booking->delivery_cost, 'BDT') }}</b>
        <small>{{ __('Provider cost') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Margin') }}</span>
        <b>{{ \App\Support\MoneyFormatter::currency((float) ($booking->margin ?? 0), 'BDT') }}</b>
        <small>{{ __('After courier cost') }}</small>
    </div>
</div>
