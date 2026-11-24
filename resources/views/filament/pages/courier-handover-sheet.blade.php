<x-filament-panels::page>
    @php
        $sheet = $this->sheet();
        $currency = app(\App\Services\CompanyContext::class)->company()?->currency ?: 'BDT';
        $money = fn (float $amount): string => \App\Support\MoneyFormatter::screenCurrency($amount, $currency);
    @endphp

    <div class="zz-pv zz-ho-page">
        <div class="zz-ho-bar">
            <label class="zz-ho-field">
                <span>{{ __('Courier') }}</span>
                <select wire:model.live="providerId">
                    @foreach ($this->providers() as $provider)
                        <option value="{{ $provider->id }}">{{ $provider->name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="zz-ho-field">
                <span>{{ __('Day') }}</span>
                <input type="date" wire:model.live="date">
            </label>

            @if ($sheet && $this->printUrl())
                <x-filament::button tag="a" :href="$this->printUrl()" target="_blank" rel="noopener" icon="heroicon-o-printer" class="zz-ho-print">
                    {{ __('Print sheet') }}
                </x-filament::button>
            @endif
        </div>

        @if ($sheet)
            <div class="zz-ho-stats">
                <div class="zz-ho-stat">
                    <span>{{ __('Parcels') }}</span>
                    <b>{{ number_format($sheet['parcels']) }}</b>
                </div>
                <div class="zz-ho-stat">
                    <span>{{ __('Cash to collect') }}</span>
                    <b>{{ $money((float) $sheet['cod_total']) }}</b>
                </div>
            </div>

            @if ($sheet['rows']->isEmpty())
                <div class="zz-ho-empty">
                    <x-filament::icon icon="heroicon-o-inbox" class="h-5 w-5" />
                    <p>{{ __('No parcels were booked with this courier on this day.') }}</p>
                </div>
            @else
                <div class="zz-ho-table">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>{{ __('Invoice') }}</th>
                                <th>{{ __('Customer') }}</th>
                                <th>{{ __('Phone') }}</th>
                                <th>{{ __('Address') }}</th>
                                <th class="zz-ho-right">{{ __('Cash to collect') }}</th>
                                <th>{{ __('Consignment / tracking') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sheet['rows'] as $row)
                                <tr>
                                    <td class="zz-ho-num">{{ $loop->iteration }}</td>
                                    <td><b>{{ $row['invoice'] ?: '—' }}</b></td>
                                    <td>{{ $row['name'] ?: '—' }}</td>
                                    <td class="zz-ho-num">{{ $row['phone'] ?: '—' }}</td>
                                    <td class="zz-ho-address">{{ $row['address'] ?: '—' }}</td>
                                    <td class="zz-ho-right zz-ho-money">{{ $money((float) $row['cod']) }}</td>
                                    <td class="zz-ho-ref">{{ collect([$row['consignment'], $row['tracking']])->filter()->unique()->implode(' / ') ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="zz-ho-cards">
                    @foreach ($sheet['rows'] as $row)
                        <div class="zz-cl-card zz-ho-card">
                            <div class="zz-cl-top">
                                <div class="zz-cl-identity">
                                    <b>{{ $row['invoice'] ?: __('No invoice') }}</b>
                                    <span>{{ $row['name'] ?: '—' }}@if ($row['phone']) · {{ $row['phone'] }} @endif</span>
                                </div>
                                <span class="zz-ho-card-money">{{ $money((float) $row['cod']) }}</span>
                            </div>

                            @if ($row['address'])
                                <p class="zz-cl-note">{{ $row['address'] }}</p>
                            @endif

                            @if (collect([$row['consignment'], $row['tracking']])->filter()->isNotEmpty())
                                <div class="zz-cl-meta">
                                    @if ($row['consignment'])
                                        <span class="zz-cl-chip">{{ $row['consignment'] }}</span>
                                    @endif
                                    @if ($row['tracking'])
                                        <span class="zz-cl-chip">{{ $row['tracking'] }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        @else
            <div class="zz-ho-empty">
                <x-filament::icon icon="heroicon-o-truck" class="h-5 w-5" />
                <p>{{ __('Set up a courier first.') }}</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
