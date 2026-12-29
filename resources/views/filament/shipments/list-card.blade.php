@php
    use App\Filament\Resources\Shipments\ShipmentResource;
    use App\Support\LocalTime;
@endphp

<x-record-card :title="$record->tracking_number" :sub="$record->carrier">
    <x-slot:aside>
        <x-filament::badge :color="ShipmentResource::statusColor($record->status)">{{ ShipmentResource::statusLabel($record->status) }}</x-filament::badge>
    </x-slot:aside>
    @if (($showPurchase ?? true) && $record->purchase)
        <div class="zz-rcard-body">{{ $record->purchase->purchase_number }}</div>
    @endif
    <div class="zz-rcard-meta">
        <span>{{ ShipmentResource::modeLabel($record->transport_mode) }}</span>
        @if ($record->container)
            <span>{{ $record->container->container_number }}</span>
        @endif
        @if ($record->estimated_arrival)
            <span>{{ __('Estimated arrival') }}: {{ LocalTime::date($record->estimated_arrival) }}</span>
        @endif
    </div>
</x-record-card>
