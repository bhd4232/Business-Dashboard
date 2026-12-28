@php
    use App\Filament\Resources\Containers\ContainerResource;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;

    $route = implode(' → ', array_filter([$record->origin, $record->destination]));
@endphp

<x-record-card :title="$record->container_number" :sub="$record->shipping_line">
    <x-slot:aside>
        <x-filament::badge :color="ContainerResource::statusColor($record->status)">{{ ContainerResource::statusLabel($record->status) }}</x-filament::badge>
    </x-slot:aside>
    @if ($route !== '')
        <div class="zz-rcard-body">{{ $route }}</div>
    @endif
    <div class="zz-rcard-meta">
        @if ($record->estimated_arrival)
            <span>{{ __('Estimated arrival') }}: {{ LocalTime::date($record->estimated_arrival) }}</span>
        @endif
        @if ($record->shipments_count > 0)
            <span>{{ __('Shipments') }}: {{ BanglaDigits::numberFormat($record->shipments_count) }}</span>
        @endif
    </div>
</x-record-card>
