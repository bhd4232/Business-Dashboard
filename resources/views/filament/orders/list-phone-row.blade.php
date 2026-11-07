{{-- Orders list on a phone, one row under the invoice and date (owner request 2026-11-07): the order status, the courier status, and the courier's name with its parcel ID. Wraps onto a second line on a narrow screen. --}}
<span class="zz-ol-prow">
    <x-filament::badge :color="$statusColor" class="zz-ol-pill zz-ol-pill-dot">{{ $statusLabel }}</x-filament::badge>
    <x-filament::badge :color="$deliveryColor" class="zz-ol-pill">{{ $deliveryLabel }}</x-filament::badge>
    @if ($courier)
        @include('filament.orders.list-courier-line', ['name' => $courier['name'], 'parcel' => $courier['parcel'], 'logo' => $courier['logo'] ?? null, 'url' => $url])
    @elseif (! $usesCourier)
        <span class="zz-ol-courier"><span class="zz-ol-courier-name">{{ $methodLabel }}</span></span>
    @endif
</span>
