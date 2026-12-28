<x-filament-panels::page>
    {{ $this->filtersForm }}

    @php
        $rows = $this->rows();
    @endphp

    @include('filament.reseller.partials.balance-statement', ['statement' => [...$this->statement(), 'rows' => $rows], 'currency' => $this->currency(), 'limit' => $this->limit])

    @if ($rows->count() > $this->limit)
        <div class="flex justify-center">
            <x-filament::button color="gray" wire:click="showMore">{{ __('Show more') }}</x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
