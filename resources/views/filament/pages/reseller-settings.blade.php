<x-filament-panels::page>
    @if ($this->company())
        <form id="reseller-settings-form" wire:submit="save" class="space-y-6">
            {{ $this->form }}

            <div class="zz-reseller-settings-footer">
                <x-filament::button type="submit" icon="heroicon-o-check">
                    {{ __('Save changes') }}
                </x-filament::button>
            </div>
        </form>
    @else
        <x-filament::empty-state
            heading="{{ __('Choose a company first: reseller settings belong to one company.') }}"
            icon="heroicon-o-building-office-2"
        />
    @endif
</x-filament-panels::page>
