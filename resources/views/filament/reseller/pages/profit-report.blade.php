<x-filament-panels::page>
    <x-filament::section :heading="__('Sales and profit')">
        <table class="rp-months-table">
            <thead>
                <tr>
                    <th>{{ __('Period') }}</th>
                    <th>{{ __('Orders') }}</th>
                    <th>{{ __('Sales') }}</th>
                    <th>{{ __('My profit') }}</th>
                    <th>{{ __('Return cost') }} <x-info-tip :text="__('What you bore on these orders: the return charge, the delivery charge of an extra parcel, and the delivery charge kept on a returned zero-condition order.')" /></th>
                    <th>{{ __('My expenses') }}</th>
                    <th>{{ __('Net profit') }}</th>
                    <th>{{ __('Delivered') }}</th>
                    <th>{{ __('Returned') }}</th>
                    <th>{{ __('Return rate') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->periods() as $period)
                    <tr>
                        <td class="font-semibold">{{ $period['label'] }}</td>
                        <td class="tabular-nums">{{ $period['orders'] }}</td>
                        <td class="tabular-nums">{{ $period['sales'] }}</td>
                        <td class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $period['profit'] }}</td>
                        <td class="tabular-nums">{{ $period['return_cost'] }}</td>
                        <td class="tabular-nums">{{ $period['expenses'] }}</td>
                        <td class="font-semibold tabular-nums">{{ $period['net_profit'] }}</td>
                        <td class="tabular-nums">{{ $period['delivered'] }}</td>
                        <td class="tabular-nums">{{ $period['returned'] }}</td>
                        <td class="tabular-nums">{{ $period['return_rate'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
