{{-- Orders list on a phone: Total, Paid and Due side by side (phone design, owner request 2026-11-06). Spans only: it sits inside a table cell's text. --}}
@php
    $money = fn ($amount): string => \App\Support\MoneyFormatter::screenCurrency($amount, 'BDT');
    $closed = in_array($order->status, [\App\Models\Order::STATUS_CANCELLED, \App\Models\Order::STATUS_RETURNED, \App\Models\Order::STATUS_REFUNDED], true);
    $owes = ! $closed && (float) $order->due_amount > 0;
@endphp
<span class="zz-ol-money">
    <span class="zz-ol-money-cell"><span class="zz-ol-money-l">{{ __('Total') }}</span><span class="zz-ol-money-v">{{ $money($order->total_amount) }}</span></span>
    <span class="zz-ol-money-cell"><span class="zz-ol-money-l">{{ __('Paid') }}</span><span class="zz-ol-money-v zz-ol-due-ok">{{ $money($order->paid_amount) }}</span></span>
    <span class="zz-ol-money-cell"><span class="zz-ol-money-l">{{ __('Due') }}</span><span class="zz-ol-money-v {{ $owes ? 'zz-ol-due-bad' : 'zz-ol-due-ok' }}">{{ $money($closed ? 0 : $order->due_amount) }}</span></span>
</span>
