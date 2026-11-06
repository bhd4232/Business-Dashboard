<x-filament-panels::page>
    <div class="rp-note rp-note-in" role="note">
        <x-filament::icon icon="heroicon-o-information-circle"  />
        <div>{{ __('Save the numbers you get paid on once, then pick one when you request a withdrawal. A saved account can be changed or removed at any time — requests you already sent are not affected.') }}</div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
