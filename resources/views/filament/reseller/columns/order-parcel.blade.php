@php
    /** @var \App\Models\Order $record */
    $record = $getRecord();
    $courier = \App\Filament\Reseller\Pages\Orders::courierFor($record);
@endphp
@if ($courier && filled($courier['parcel']))
    <div class="flex flex-col items-start gap-0.5">
        <span class="text-sm">{{ $courier['parcel'] }}</span>
        @if ($courier['url'])
            @include('filament.reseller.partials.copy-tracking-link', ['url' => $courier['url']])
        @endif
    </div>
@else
    <span class="text-sm text-gray-400">—</span>
@endif
