@php
    use App\Support\MoneyFormatter;
    $balances = $this->balances();
    $currency = $this->currency();
    $minimum = $this->minimumWithdrawal();
@endphp

<x-filament-panels::page>
    @include('filament.reseller.partials.stat-grid', ['stats' => [
        ['label' => __('Available to withdraw'), 'value' => MoneyFormatter::screenCurrency($balances['available'], $currency), 'color' => $balances['available'] < 0 ? 'danger' : null],
        ['label' => __('Waiting for delivery'), 'value' => MoneyFormatter::screenCurrency($balances['pending'], $currency)],
        ['label' => __('Withdrawal in process'), 'value' => MoneyFormatter::screenCurrency($balances['in_process'], $currency)],
        ['label' => __('Total withdrawn'), 'value' => MoneyFormatter::screenCurrency($balances['withdrawn'], $currency)],
    ]])

    @if ($minimum > 0)
        <div class="rp-note rp-note-in" role="note" data-minimum-withdrawal>
            <x-filament::icon icon="heroicon-o-information-circle"  />
            <div>{{ __('Minimum withdrawal: :amount', ['amount' => MoneyFormatter::screenCurrency($minimum, $currency)]) }}</div>
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
