@php
    use App\Models\Shipment;
    use App\Support\Lang;

    $shipment = $record;
    $status = __(Lang::map(Shipment::STATUSES)[$shipment->status] ?? ucfirst((string) $shipment->status));
    $tone = match ($shipment->status) {
        'received' => 'ok',
        'cancelled' => 'bad',
        'shipped', 'in_transit', 'customs' => 'warn',
        'booked' => 'info',
        default => 'plain',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $shipment->tracking_number }}</b>
            <span>{{ collect([$shipment->carrier, \App\Filament\Resources\Shipments\ShipmentResource::transportModes()[$shipment->transport_mode] ?? null])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        @if ($shipment->purchase?->purchase_number)
            <span class="zz-cl-chip">{{ __('Purchase') }} {{ $shipment->purchase->purchase_number }}</span>
        @endif
        <span>{{ $shipment->container?->container_number ?: __('Not assigned') }}</span>
    </div>

    @if ($shipment->estimated_arrival || $shipment->received_at)
        <div class="zz-cl-meta">
            @if ($shipment->estimated_arrival)
                <span>{{ __('ETA') }} {{ $shipment->estimated_arrival->localFormat('d M Y') }}</span>
            @endif
            @if ($shipment->received_at)
                <span>{{ __('Received') }} {{ $shipment->received_at->localFormat('d M Y') }}</span>
            @endif
        </div>
    @endif
</div>
