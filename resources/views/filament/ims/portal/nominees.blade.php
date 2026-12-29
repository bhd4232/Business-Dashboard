<x-filament-panels::page>
    <form wire:submit="save" class="flex flex-col gap-6">
        <x-filament::section>
            {{ $this->form }}
        </x-filament::section>

        @unless ($this->isStaffPreview())
            <div>
                <x-filament::button type="submit" size="lg">{{ __('Save nominees') }}</x-filament::button>
            </div>
        @endunless
    </form>
</x-filament-panels::page>
