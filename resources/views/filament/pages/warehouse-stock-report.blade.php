<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">
            {{ __('Stock by warehouse') }}
        </x-slot>

        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
