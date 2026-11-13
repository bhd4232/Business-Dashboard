<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">
            {{ __('Transfer history') }}
        </x-slot>

        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
