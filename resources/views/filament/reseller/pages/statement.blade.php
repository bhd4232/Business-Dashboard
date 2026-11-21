<x-filament-panels::page>
    @include('filament.reseller.partials.balance-statement', ['statement' => $this->statement(), 'currency' => $this->currency(), 'limit' => $this->limit])

    @if ($this->statement()['rows']->count() > $this->limit)
        <div class="flex justify-center">
            <x-filament::button color="gray" wire:click="showMore">{{ __('Show more') }}</x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
