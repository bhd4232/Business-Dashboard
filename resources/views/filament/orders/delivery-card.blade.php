{{--
    The "Delivery" card of an instant-delivery or office-pickup order (owner request 2026-11-06), in place of the Courier card.
    Shared by the phone layout (prefix zz-ov) and the wide layout (prefix zz-od); the buttons are the page's own actions.
    Needs: $order, $actions, $money (a closure), $p (CSS prefix).
--}}
@php
    use App\Models\Order;

    $buttons = array_filter(array_map(fn (string $name): ?array => $actions[$name] ?? null, ['markHandedOver', 'completePayment', 'recordDeliveryFee']));
    $shopFee = $order->shopPaidDeliveryFee();
@endphp

<div class="{{ $p }}-card" data-delivery-card>
    <h3 class="{{ $p }}-h"><x-filament::icon :icon="$order->isPickup() ? 'heroicon-o-building-storefront' : 'heroicon-o-bolt'" class="{{ $p }}-i {{ $p }}-sm" />{{ $order->isPickup() ? __('Office pickup') : __('Instant delivery') }}</h3>
    <div class="{{ $p }}-kv">
        <div><span>{{ __('Delivery Status') }}</span><b>{{ $order->deliveryStatusLabel() }}</b></div>
        @if ($order->isInstantDelivery())
            <div><span>{{ __('Instant service') }}</span><b>{{ filled($order->instant_service) ? $order->instantServiceLabel() : '—' }}</b></div>
        @endif
        <div><span>{{ $order->isPickup() ? __('Collected by') : __('Rider / tracking') }}</span><b>{{ $order->delivery_reference ?: '—' }}</b></div>
        @if ($order->handed_over_at)
            <div><span>{{ $order->isPickup() ? __('Collected at') : __('Handed to the rider at') }}</span><b>{{ $order->handed_over_at->localFormat('d M Y, h:i A') }}</b></div>
        @endif
        <div><span>{{ __('Paid') }}</span><b>{{ $money($order->paid_amount) }}</b></div>
        <div><span>{{ __('Due') }}</span><b>{{ $money($order->due_amount) }}</b></div>
        @if ($shopFee > 0)
            <div><span>{{ __('Delivery fee we paid') }}</span><b>{{ $money($shopFee) }}</b></div>
            <div><span>{{ __('Order value after the fee') }}</span><b>{{ $money($order->netAfterShopPaidFee()) }}</b></div>
        @endif
    </div>
    @foreach ($buttons as $action)
        @if ($p === 'zz-ov')
            <div class="zz-ov-acts zz-ov-one">
                <button type="button" wire:click="mountAction('{{ $action['name'] }}')" class="zz-ov-btn {{ $action['name'] === 'recordDeliveryFee' ? '' : 'zz-ov-pri' }}"><x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-ov-i zz-ov-sm" />{{ $action['label'] }}</button>
            </div>
        @else
            <button type="button" wire:click="mountAction('{{ $action['name'] }}')" class="zz-od-btn {{ $action['name'] === 'recordDeliveryFee' ? '' : 'zz-od-pri' }} zz-od-full"><x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-od-i zz-od-sm" />{{ $action['label'] }}</button>
        @endif
    @endforeach
</div>
