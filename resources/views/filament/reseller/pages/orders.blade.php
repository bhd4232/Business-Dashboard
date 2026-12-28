@php
    use App\Support\MoneyFormatter;
    $figures = $this->summaryFigures();
    $currency = $this->reseller()->company?->currency ?: 'BDT';
@endphp

<x-filament-panels::page>
    {{-- Large screens: four figures above the table (owner-approved boards, 2026-11-06) --}}
    <div class="hidden md:block" data-orders-figures>
        @include('filament.reseller.partials.stat-grid', ['hero' => false, 'stats' => [
            ['label' => __('All orders'), 'value' => $figures['all']],
            ['label' => __('Waiting for delivery'), 'value' => $figures['shipping'], 'note' => __('On the way to the customer')],
            ['label' => __('Completed'), 'value' => $figures['completed']],
            ['label' => __('Pending profit'), 'value' => MoneyFormatter::screenCurrency($figures['pending_profit'], $currency), 'note' => __('Payable after delivery'), 'color' => 'success'],
        ]])
    </div>

    @if ($this->activeStage())
        <p class="sr-only" role="status">{{ __('Showing :stage orders only.', ['stage' => $this->activeStageLabel()]) }}</p>
    @endif

    @if (filled(trim((string) $this->search)))
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" data-order-url-search>
            <span class="inline-flex items-center gap-2 rounded-full bg-primary-50 px-3 py-1 font-medium text-primary-700 ring-1 ring-primary-600/20 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-400/20">
                <span>{{ __('Showing order :order', ['order' => trim((string) $this->search)]) }}</span>
                <button type="button" wire:click="clearSearch" class="rounded-full p-0.5 hover:bg-primary-100 dark:hover:bg-primary-500/20" aria-label="{{ __('Show all orders') }}">
                    <x-filament::icon icon="heroicon-m-x-mark" class="h-3.5 w-3.5" />
                </button>
            </span>
        </div>
    @endif

    {{ $this->table }}

    @include('filament.reseller.partials.load-more')
</x-filament-panels::page>
