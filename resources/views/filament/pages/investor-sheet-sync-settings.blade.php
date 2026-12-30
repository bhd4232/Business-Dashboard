<x-filament-panels::page>
    @if ($this->company())
        <form id="investor-sheet-sync-form" wire:submit="save">
            {{ $this->form }}

            <div class="zz-investor-portal-settings-footer">
                <x-filament::button type="submit" icon="heroicon-o-check">
                    {{ __('Save changes') }}
                </x-filament::button>
            </div>
        </form>
    @else
        <x-filament::empty-state
            heading="{{ __('Select a company first') }}"
            description="{{ __('Choose a company first: the Google Sheet sync belongs to one company.') }}"
            icon="heroicon-o-building-office-2"
        />
    @endif
</x-filament-panels::page>
