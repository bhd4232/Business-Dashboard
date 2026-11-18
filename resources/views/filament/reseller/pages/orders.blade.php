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

    {{ $this->table }}

    @include('filament.reseller.partials.load-more')
</x-filament-panels::page>
