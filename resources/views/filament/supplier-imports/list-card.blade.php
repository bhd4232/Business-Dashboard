@php
    use App\Models\SupplierImport;
    use App\Support\BanglaDigits;
    use App\Support\Lang;
    use App\Support\LocalTime;

    $items = count($record->payload['items'] ?? []);
    [$label, $color] = match ($record->status) {
        SupplierImport::STATUS_PENDING => [__('Waiting for review'), 'warning'],
        SupplierImport::STATUS_IMPORTED => [__('Imported'), 'success'],
        SupplierImport::STATUS_DISCARDED => [__('Discarded'), 'gray'],
        default => [$record->status, 'gray'],
    };
@endphp

<x-record-card :title="$record->title" :sub="Lang::map(SupplierImport::SOURCES)[$record->source] ?? strtoupper($record->source)">
    <x-slot:aside>
        <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
    </x-slot:aside>
    <div class="zz-rcard-meta">
        <span>{{ __('Items') }}: {{ BanglaDigits::numberFormat($items) }}</span>
        <span>{{ LocalTime::dateTime($record->created_at) }}</span>
    </div>
</x-record-card>
