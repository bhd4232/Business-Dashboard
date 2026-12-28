@php
    use App\Support\BanglaDigits;

    $short = max((int) $record->reorder_level - (int) $record->stock, 0);
@endphp

<x-record-card :title="$record->name" :sub="$record->sku">
    <x-slot:aside>
        <x-filament::badge :color="$record->isLowStock() ? 'danger' : 'success'">
            {{ __('In Stock') }}: {{ BanglaDigits::localize((string) $record->stock) }}
        </x-filament::badge>
    </x-slot:aside>
    @if ($record->reorder_level > 0 || $record->category)
        <div class="zz-rcard-meta">
            @if ($record->category)
                <span>{{ $record->category->name }}</span>
            @endif
            @if ($record->reorder_level > 0)
                <span>{{ __('Reorder Level') }}: {{ BanglaDigits::localize((string) $record->reorder_level) }}</span>
            @endif
            @if ($short > 0)
                <span class="font-semibold text-danger-600 dark:text-danger-400">{{ __('Short By') }}: {{ BanglaDigits::localize((string) $short) }}</span>
            @endif
        </div>
    @endif
</x-record-card>
