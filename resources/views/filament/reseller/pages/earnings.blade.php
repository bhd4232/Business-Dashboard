@php
    use App\Support\MoneyFormatter;
    $currency = $this->currency();
    $figures = $this->figures();
    $months = $this->monthlyTotals();
@endphp

<x-filament-panels::page>
    @include('filament.reseller.partials.stat-grid', ['stats' => array_values(array_filter([
        ['label' => __('Payable'), 'value' => MoneyFormatter::screenCurrency($figures['available'], $currency), 'note' => __('Available to withdraw'), 'color' => $figures['available'] < 0 ? 'danger' : 'success'],
        ['label' => __('Waiting for delivery'), 'value' => MoneyFormatter::screenCurrency($figures['pending'], $currency), 'note' => trans_choice(':count order|:count orders', $figures['pending_orders'], ['count' => \App\Support\BanglaDigits::number($figures['pending_orders'])])],
        ['label' => __('Withdrawal in process'), 'value' => MoneyFormatter::screenCurrency($figures['in_process'], $currency), 'note' => trans_choice(':count request|:count requests', $figures['in_process_requests'], ['count' => \App\Support\BanglaDigits::number($figures['in_process_requests'])])],
        ['label' => __('Total withdrawn'), 'value' => MoneyFormatter::screenCurrency($figures['withdrawn'], $currency), 'note' => __('So far')],
        $figures['team'] === null ? null : ['label' => __('Referral team share'), 'value' => MoneyFormatter::screenCurrency($figures['team'], $currency), 'note' => __('Earned so far, part of your balance')],
    ]))])

    @if ($months !== [])
        <x-filament::section :heading="\App\Support\InfoTip::heading(__('Monthly totals'), __('How much you earned each month'))" collapsible class="rp-months">
            <table class="rp-months-table">
                <thead>
                    <tr>
                        <th>{{ __('Month') }}</th>
                        <th>{{ __('Orders') }}</th>
                        <th>{{ __('Pending') }}</th>
                        <th>{{ __('Payable') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($months as $month)
                        <tr>
                            <td class="font-semibold">{{ $month['month'] }}</td>
                            <td class="tabular-nums">{{ \App\Support\BanglaDigits::number($month['orders']) }}</td>
                            <td class="tabular-nums">{{ $month['pending'] }}</td>
                            <td class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $month['payable'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif

    {{ $this->table }}

    @include('filament.reseller.partials.load-more')
</x-filament-panels::page>
