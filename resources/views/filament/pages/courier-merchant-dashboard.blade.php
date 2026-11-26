<x-filament-panels::page>
    <div class="zz-pv zz-cd-page zz-cd-dash">
        @php
            $providers = $this->providers();
        @endphp

        @if ($providers->isEmpty())
            <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
                <p class="text-sm">
                    {{ __('No courier providers configured for this company yet. Add one on') }}
                    <a href="{{ \App\Filament\Resources\CourierProviders\CourierProviderResource::getUrl() }}" class="underline font-medium">
                        {{ __('Courier → Providers') }}
                    </a>
                    {{ __('to enable balance, consignment, return, and payment data here.') }}
                </p>
            </x-filament::section>
        @else
            @php
                $summary = $this->summary();
                $counts = $summary['counts'];
                $performance = $summary['performance'];
                $balances = $this->balances();
                $recentReturns = $this->recentReturns();
                $statusDefinitions = $this->statusCardDefinitions();
                $money = fn (float $amount): string => \App\Support\MoneyFormatter::screenCurrency($amount);
                $number = fn (int $value): string => \App\Support\BanglaDigits::numberFormat($value);
            @endphp

            @if ($this->hasMultipleActiveProviders())
                <div class="zz-cd-filter">
                    {{ $this->form }}
                </div>
            @endif

            <div class="zz-cd-kpis">
                <button
                    type="button"
                    wire:click="mountAction('bookingStatus', { key: 'in_progress' })"
                    class="zz-cd-kpi is-warning"
                >
                    <span class="zz-cd-kpi-head">
                        <span class="zz-cd-kpi-icon"><x-filament::icon icon="heroicon-o-truck" /></span>
                        <span class="zz-cd-kpi-label">{{ __('In Progress') }}</span>
                    </span>
                    <b class="zz-cd-kpi-value">{{ $number($counts['in_progress']) }}</b>
                    <small class="zz-cd-kpi-note">{{ __('Total Bookings') }}: {{ $number($counts['all']) }}</small>
                </button>

                <button
                    type="button"
                    wire:click="mountAction('bookingStatus', { key: 'delivered' })"
                    class="zz-cd-kpi is-success"
                >
                    <span class="zz-cd-kpi-head">
                        <span class="zz-cd-kpi-icon"><x-filament::icon icon="heroicon-o-check-circle" /></span>
                        <span class="zz-cd-kpi-label">{{ __('Delivered') }}</span>
                    </span>
                    <b class="zz-cd-kpi-value">{{ $number($counts['delivered']) }}</b>
                    <small class="zz-cd-kpi-note">{{ __('Partial Delivered') }}: {{ $number($counts['partial_delivered']) }}</small>
                </button>

                <button
                    type="button"
                    wire:click="mountAction('bookingStatus', { key: 'returned' })"
                    class="zz-cd-kpi is-danger"
                >
                    <span class="zz-cd-kpi-head">
                        <span class="zz-cd-kpi-icon"><x-filament::icon icon="heroicon-o-arrow-uturn-left" /></span>
                        <span class="zz-cd-kpi-label">{{ __('Returned') }}</span>
                    </span>
                    <b class="zz-cd-kpi-value">{{ $number($counts['returned']) }}</b>
                    <small class="zz-cd-kpi-note">{{ __('Cancelled') }}: {{ $number($counts['cancelled']) }} · {{ __('Failed') }}: {{ $number($counts['failed']) }}</small>
                </button>

                <div class="zz-cd-kpi is-primary">
                    <span class="zz-cd-kpi-head">
                        <span class="zz-cd-kpi-icon"><x-filament::icon icon="heroicon-o-banknotes" /></span>
                        <span class="zz-cd-kpi-label">{{ __('Delivered COD') }}</span>
                    </span>
                    <b class="zz-cd-kpi-value">{{ $money($summary['delivered_cod']) }}</b>
                    <small class="zz-cd-kpi-note">{{ __('Margin') }}: {{ $summary['margin'] !== null ? $money((float) $summary['margin']) : '—' }}</small>
                </div>
            </div>

            @if ($balances->isEmpty())
                <div class="zz-cd-notice">
                    <x-filament::icon icon="heroicon-o-information-circle" class="zz-cd-notice-icon" />
                    <span>{{ __('No active courier with a balance check is configured.') }}</span>
                    <a href="{{ \App\Filament\Resources\CourierProviders\CourierProviderResource::getUrl() }}">{{ __('Courier → Providers') }}</a>
                </div>
            @endif

            <div class="zz-cd-split {{ $balances->isEmpty() ? 'is-single' : '' }}">
                @if ($balances->isNotEmpty())
                    <x-filament::section
                        icon="heroicon-o-banknotes"
                        :heading="$this->selectedProviderId() ? __('Balance') : __('Courier Balances')"
                        class="zz-cd-balance-card"
                    >
                        @foreach ($balances as $row)
                            <div class="zz-cd-balance">
                                <div class="zz-cd-balance-main">
                                    <span class="zz-cd-balance-name">{{ $row['provider']->name }}</span>

                                    @if (! $row['supported'])
                                        {{-- info-tip:keep (status of this courier) --}}
                                        <span class="zz-cd-balance-note">{{ __('This courier doesn\'t expose a balance check.') }}</span>
                                    @elseif ($row['amount'] !== null)
                                        <b class="zz-cd-balance-amount">{{ $money((float) $row['amount']) }}</b>
                                    @else
                                        <span class="zz-cd-balance-note">{{ $row['error'] ?? __('Balance unavailable.') }}</span>
                                    @endif
                                </div>

                                @if ($row['supported'])
                                    <x-filament::icon-button
                                        icon="heroicon-o-arrow-path"
                                        label="Refresh {{ $row['provider']->name }} balance"
                                        wire:click="refreshBalance({{ $row['provider']->id }})"
                                    />
                                @endif
                            </div>
                        @endforeach
                    </x-filament::section>
                @endif

                <x-filament::section
                    icon="heroicon-o-chart-pie"
                    :heading="__('Delivery Performance')"
                    class="zz-cd-performance-card"
                >
                    @forelse ($performance as $row)
                        @php
                            $successWidth = max(0, min(100, (float) $row->success_rate));
                            $returnWidth = max(0, min(100, (float) $row->return_rate));
                        @endphp

                        <div class="zz-cd-perf">
                            <div class="zz-cd-perf-head">
                                <div class="zz-cd-perf-id">
                                    <b>{{ $row->name }}</b>
                                    <span>{{ __(\App\Models\CourierProvider::DRIVERS[$row->driver] ?? $row->driver) }}</span>
                                </div>
                                <div class="zz-cd-perf-total">
                                    <b>{{ $number((int) $row->total) }}</b>
                                    <span>{{ __('Total Bookings') }}</span>
                                </div>
                            </div>

                            <div class="zz-cd-perf-body">
                                <div class="zz-cd-perf-rates">
                                    <div class="zz-cd-rate">
                                        <div class="zz-cd-rate-head">
                                            <span>{{ __('Success Rate') }}</span>
                                            <b>{{ $row->success_rate }}%</b>
                                        </div>
                                        <div class="zz-cd-rate-track">
                                            <i class="is-ok" style="width: {{ $successWidth }}%"></i>
                                        </div>
                                    </div>

                                    <div class="zz-cd-rate">
                                        <div class="zz-cd-rate-head">
                                            <span>{{ __('Return Rate') }}</span>
                                            <b>{{ $row->return_rate }}%</b>
                                        </div>
                                        <div class="zz-cd-rate-track">
                                            <i class="is-bad" style="width: {{ $returnWidth }}%"></i>
                                        </div>
                                    </div>
                                </div>

                                <div class="zz-cd-perf-money">
                                    <div>
                                        <span>{{ __('Delivered COD') }}</span>
                                        <b>{{ $money((float) $row->delivered_cod) }}</b>
                                    </div>
                                    <div>
                                        <span>{{ __('Margin') }}</span>
                                        <b>
                                            @if ($row->total_margin !== null)
                                                {{ $money((float) $row->total_margin) }}
                                            @else
                                                &mdash;
                                            @endif
                                        </b>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="zz-cd-empty">{{ __('No bookings yet.') }}</p>
                    @endforelse
                </x-filament::section>
            </div>

            <div class="zz-cd-block">
                <div class="zz-cd-block-head">
                    <h2 class="zz-cd-block-title">{{ __('Booking Status Summary') }} <x-info-tip :text="__('Click a card to see those bookings.')" /></h2>
                </div>

                <div class="zz-cd-status-grid">
                    @foreach ($statusDefinitions as $statusKey => $statusDefinition)
                        @php
                            [$statusTint, $statusTintHover] = \App\Filament\Pages\CourierMerchantDashboard::statCardTint($statusDefinition['color']);
                        @endphp

                        <button
                            type="button"
                            wire:click="mountAction('bookingStatus', { key: '{{ $statusKey }}' })"
                            class="zz-cd-status {{ $statusKey === 'all' ? 'is-all' : '' }} {{ $statusTint }} {{ $statusTintHover }}"
                        >
                            <span class="zz-cd-status-icon"><x-filament::icon :icon="$statusDefinition['icon']" /></span>
                            <span class="zz-cd-status-label">{{ $statusDefinition['label'] }}</span>
                            <b class="zz-cd-status-count">{{ $number($counts[$statusKey] ?? 0) }}</b>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="zz-cd-block zz-cd-manage">
                <h2 class="zz-cd-block-title">{{ __('Manage') }}</h2>
                @livewire(
                    \App\Filament\Pages\CourierWidgets\CourierQuickLinksWidget::class,
                    ['providerId' => $this->selectedProviderId()],
                    key('courier-quick-links-'.($this->selectedProviderId() ?? 'all'))
                )
            </div>

            <x-filament::section icon="heroicon-o-arrow-uturn-left" :heading="__('Recent Returns')" class="zz-cd-returns-card">
                <x-slot name="afterHeader">
                    <a href="{{ \App\Filament\Resources\CourierReturns\CourierReturnResource::getUrl() }}" class="text-sm underline text-gray-500 dark:text-gray-400">
                        {{ __('View all') }}
                    </a>
                </x-slot>

                @if ($recentReturns->isEmpty())
                    <p class="zz-cd-empty">{{ __('No return requests yet.') }}</p>
                @else
                    <div class="zz-cd-table overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 dark:text-gray-400">
                                    <th class="py-1 pr-4">{{ __('Tracking ID') }}</th>
                                    <th class="py-1 pr-4">{{ __('Courier') }}</th>
                                    <th class="py-1 pr-4">{{ __('Invoice') }}</th>
                                    <th class="py-1 pr-4">{{ __('Status') }}</th>
                                    <th class="py-1 pr-4">{{ __('Reason') }}</th>
                                    <th class="py-1">{{ __('Requested') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentReturns as $return)
                                    <tr class="border-t border-gray-100 dark:border-white/5">
                                        <td class="py-1.5 pr-4">{{ $return->booking?->tracking_id ?? '-' }}</td>
                                        <td class="py-1.5 pr-4">{{ $return->provider?->name ?? '-' }}</td>
                                        <td class="py-1.5 pr-4">{{ $return->booking?->order?->order_number ?? '-' }}</td>
                                        <td class="py-1.5 pr-4">
                                            <x-filament::badge>
                                                {{ __(\App\Support\Lang::map(\App\Models\CourierReturn::STATUSES)[$return->status] ?? $return->status) }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="py-1.5 pr-4">{{ $return->reason ?? '-' }}</td>
                                        <td class="py-1.5">{{ $return->requested_at?->localFormat('d M Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="zz-cd-cards">
                        @foreach ($recentReturns as $return)
                            @include('filament.courier.returns-card', ['record' => $return])
                        @endforeach
                    </div>
                @endif
            </x-filament::section>

            <h2 class="zz-cd-block-title zz-cd-phone-only">{{ __('Recent Consignments') }}</h2>

            {{ $this->table }}
        @endif
    </div>
</x-filament-panels::page>
