@php
    $order = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-supplier-order-media">
        <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $order->supplier?->name ?: __('Supplier') }}</p>
        <h2>{{ $order->order_number }}</h2>
        <p class="zz-pd-sub">{{ \App\Support\LocalTime::date($order->order_date) }}@if ($order->customer_name) · {{ $order->customer_name }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $order->status === 'delivered' ? 'ok' : (in_array($order->status, ['returned','cancelled'], true) ? 'bad' : 'warn') }}">{{ __(\App\Models\SupplierOrder::STATUSES[$order->status] ?? $order->status) }}</span>
            <span class="zz-pd-chip">{{ __('Pieces') }} {{ \App\Support\BanglaDigits::numberFormat($order->totalPieces()) }}</span>
            @if ($order->customer_phone)
                <span class="zz-pd-chip">{{ $order->customer_phone }}</span>
            @endif
        </div>
    </div>
</div>
