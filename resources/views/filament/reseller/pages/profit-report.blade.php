<x-filament-panels::page>
    <x-filament::section :heading="__('Sales and profit')">
        {{-- One row per period; on a phone each row is a card with the column names beside the figures. --}}
        <table class="rp-months-table rp-period-table">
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
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Orders') }}</span>{{ \App\Support\BanglaDigits::number($period['orders']) }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Sales') }}</span>{{ $period['sales'] }}</td>
                        <td class="tabular-nums font-semibold text-success-700 dark:text-success-400"><span class="rp-cell-label">{{ __('My profit') }}</span>{{ $period['profit'] }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Return cost') }} <x-info-tip :text="__('What you bore on these orders: the return charge, the delivery charge of an extra parcel, and the delivery charge kept on a returned zero-condition order.')" /></span>{{ $period['return_cost'] }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('My expenses') }}</span>{{ $period['expenses'] }}</td>
                        <td class="tabular-nums font-semibold"><span class="rp-cell-label">{{ __('Net profit') }}</span>{{ $period['net_profit'] }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Delivered') }}</span>{{ \App\Support\BanglaDigits::number($period['delivered']) }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Returned') }}</span>{{ \App\Support\BanglaDigits::number($period['returned']) }}</td>
                        <td class="tabular-nums"><span class="rp-cell-label">{{ __('Return rate') }}</span>{{ $period['return_rate'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
