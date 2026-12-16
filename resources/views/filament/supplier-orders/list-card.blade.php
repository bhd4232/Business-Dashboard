@php
    use App\Models\SupplierOrder;
    use App\Support\MoneyFormatter;

    $order = $record;
    $status = __(SupplierOrder::STATUSES[$order->status] ?? str($order->status)->headline()->toString());
    $tone = match ($order->status) {
        SupplierOrder::STATUS_DELIVERED => 'ok',
        SupplierOrder::STATUS_RETURNED, SupplierOrder::STATUS_CANCELLED => 'bad',
        default => 'info',
    };
    $pieces = trans_choice(':count piece|:count pieces', $order->totalPieces(), ['count' => $order->totalPieces()]);
@endphp

<div class="zz-supplier-order-card">
    <div class="zz-supplier-order-card-top">
        <div class="zz-supplier-order-card-identity">
            <b>{{ $order->order_number }}</b>
            <span>{{ $order->order_date?->format('d M Y') }} · {{ $pieces }}</span>
        </div>
        <span class="zz-supplier-order-card-status zz-supplier-order-card-status-{{ $tone }}">{{ __($status) }}</span>
    </div>

    <div class="zz-supplier-order-card-party">
        <span>{{ $order->supplier?->name ?: '—' }}</span>
        @if ($order->customer_name)
            <span>· {{ $order->customer_name }}</span>
        @endif
    </div>

    <div class="zz-supplier-order-card-meta">
        <span class="zz-supplier-order-card-chip">{{ __('Advance') }} {{ MoneyFormatter::currency((float) $order->advance_amount, 'BDT') }}</span>
        <span class="zz-supplier-order-card-chip">{{ __('Off account') }} {{ MoneyFormatter::currency($order->isTaken() ? $order->takenValue() : 0, 'BDT') }}</span>
    </div>

    <div class="zz-supplier-order-card-money">
        <b>{{ MoneyFormatter::currency($order->totalAmount(), 'BDT') }}</b>
        <span>{{ __('Customer pays') }}</span>
    </div>
</div>
