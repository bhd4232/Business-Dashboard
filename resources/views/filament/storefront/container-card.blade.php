@php
    use App\Models\Container;
    use App\Support\Lang;

    $container = $record;
    $status = __(Lang::map(Container::STATUSES)[$container->status] ?? ucfirst((string) $container->status));
    $tone = match ($container->status) {
        'arrived', 'released' => 'ok',
        'cancelled' => 'bad',
        'in_transit', 'customs' => 'warn',
        'booked' => 'info',
        default => 'plain',
    };
    $route = collect([$container->origin, $container->destination])->filter()->implode(' → ');
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $container->container_number }}</b>
            <span>{{ collect([$container->shipping_line, \App\Filament\Resources\Containers\ContainerResource::shipmentCount((int) $container->shipments_count)])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    @if ($route)
        <p class="zz-cl-note">{{ $route }}</p>
    @endif

    <div class="zz-cl-line">
        @if ($container->estimated_arrival)
            <span class="zz-cl-chip">{{ __('ETA') }} {{ $container->estimated_arrival->localFormat('d M Y') }}</span>
        @endif
        @if ($container->actual_arrival)
            <span>{{ __('Arrived') }} {{ $container->actual_arrival->localFormat('d M Y') }}</span>
        @endif
    </div>
</div>
