<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to configure its video providers.') }}
            </p>
        </x-filament::section>
    @else
        <x-filament::section
            icon="heroicon-o-key"
            :heading="\App\Support\InfoTip::heading('Video providers', __('Add one or more providers, each with its own API key. Staff pick which one to use in the Video Generation tool. Keys are stored encrypted per company.'))"
        >
            <form wire:submit="save" class="space-y-6">
                {{ $this->form }}
            </form>
        </x-filament::section>
    @endif
</x-filament-panels::page>
