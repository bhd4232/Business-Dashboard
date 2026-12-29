<x-filament-panels::page>
    @php
        $sheet = $this->sheet();
        $currency = app(\App\Services\CompanyContext::class)->company()?->currency ?: 'BDT';
        $money = fn (float $amount): string => \App\Support\MoneyFormatter::screenCurrency($amount, $currency);
        $number = fn (int $count): string => \App\Support\BanglaDigits::number($count);
        $numbers = fn (array $row): string => collect([$row['consignment'], $row['tracking']])->filter()->unique()->implode(' / ');
    @endphp

    <div class="space-y-6">
        <x-filament::section>
            {{ $this->form }}
        </x-filament::section>

        @if ($sheet)
            <x-filament::section>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Parcels') }}</p>
                        <p class="text-2xl font-semibold tracking-tight">{{ $number($sheet['parcels']) }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Cash to collect') }}</p>
                        <p class="text-2xl font-semibold tracking-tight">{{ $money($sheet['cod_total']) }}</p>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section>
                @if ($sheet['rows']->isEmpty())
                    <x-filament::empty-state icon="heroicon-o-clipboard-document-list" :heading="__('No parcels were booked with this courier on this day.')" :contained="false" />
                @else
                    <div class="divide-y divide-gray-200 md:hidden dark:divide-white/10">
                        @foreach ($sheet['rows'] as $row)
                            <div class="py-3 first:pt-0 last:pb-0">
                                <x-record-card :title="$row['invoice']" :phone="$row['phone']" :sub="$row['name']">
                                    <x-slot:aside><b class="text-sm text-gray-950 dark:text-white">{{ $money($row['cod']) }}</b></x-slot:aside>
                                    <div class="zz-rcard-note">{{ $row['address'] }}</div>
                                    <div class="zz-rcard-note">{{ $numbers($row) }}</div>
                                </x-record-card>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full text-left text-sm">
                            <thead class="text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-2 pr-3 font-medium">#</th>
                                    <th class="py-2 pr-3 font-medium">{{ __('Invoice') }}</th>
                                    <th class="py-2 pr-3 font-medium">{{ __('Customer') }}</th>
                                    <th class="py-2 pr-3 font-medium">{{ __('Address') }}</th>
                                    <th class="py-2 pr-3 text-right font-medium">{{ __('Cash to collect') }}</th>
                                    <th class="py-2 font-medium">{{ __('Consignment / tracking') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sheet['rows'] as $row)
                                    <tr class="border-t border-gray-200 align-top dark:border-white/10">
                                        <td class="py-2 pr-3">{{ $number($loop->iteration) }}</td>
                                        <td class="py-2 pr-3 font-medium">{{ $row['invoice'] }}</td>
                                        <td class="py-2 pr-3">
                                            {{ $row['name'] }}
                                            <span class="block text-gray-500 dark:text-gray-400">{{ $row['phone'] }}</span>
                                        </td>
                                        <td class="py-2 pr-3">{{ $row['address'] }}</td>
                                        <td class="py-2 pr-3 text-right font-medium">{{ $money($row['cod']) }}</td>
                                        <td class="py-2">{{ $numbers($row) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @else
            <x-filament::section>
                <x-filament::empty-state icon="heroicon-o-truck" :heading="__('Set up a courier first.')" :contained="false" />
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
