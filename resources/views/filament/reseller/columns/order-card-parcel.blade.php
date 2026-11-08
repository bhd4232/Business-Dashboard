@php
    /** @var \App\Models\Order $record */
    $record = $getRecord();
    $courier = \App\Filament\Reseller\Pages\Orders::courierFor($record);
@endphp
@if ($courier && filled($courier['parcel']))
    <div class="rp-card-parcel text-xs text-gray-500 dark:text-gray-400">
        {{ __('Parcel ID') }}: <b class="text-gray-950 dark:text-white">{{ $courier['parcel'] }}</b>
        @if ($courier['url'])
            @include('filament.reseller.partials.copy-tracking-link', ['url' => $courier['url'], 'compact' => true])
        @endif
    </div>
@endif
