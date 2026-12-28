@php
    $order = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Customer pays') }}</span>
        <b>{{ \App\Support\MoneyFormatter::screenCurrency($order->totalAmount(), 'BDT') }}</b>
        <small>{{ trans_choice(':count piece|:count pieces', $order->totalPieces(), ['count' => \App\Support\BanglaDigits::numberFormat($order->totalPieces())]) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Advance') }}</span>
        <b>{{ \App\Support\MoneyFormatter::screenCurrency((float) $order->advance_amount, 'BDT') }}</b>
        <small>{{ __('with :who', ['who' => __(\App\Models\SupplierOrder::COLLECTED_BY[$order->advance_collected_by] ?? $order->advance_collected_by)]) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Still to collect') }}</span>
        <b>{{ \App\Support\MoneyFormatter::screenCurrency($order->dueAmount(), 'BDT') }}</b>
        <small>{{ __('Customer balance') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Off supplier account') }}</span>
        <b>{{ \App\Support\MoneyFormatter::screenCurrency($order->isTaken() ? $order->takenValue() : 0, 'BDT') }}</b>
        <small>{{ $order->isTaken() ? __('Goods taken') : __('Not taken') }}</small>
    </div>
</div>
