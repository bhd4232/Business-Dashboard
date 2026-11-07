@php
    /** @var \App\Models\Order $record */
    $record = $getRecord();
@endphp
@if (filled($record->reseller_parcel_id))
    <div class="rp-card-parcel text-xs text-gray-500 dark:text-gray-400">{{ __('Parcel ID') }}: <b class="text-gray-950 dark:text-white">{{ $record->reseller_parcel_id }}</b></div>
@endif
