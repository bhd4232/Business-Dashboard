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
                $recentConsignments = $this->recentConsignments();
                $statusDefinitions = $this->statusCardDefinitions();
                $quickLinks = $this->quickLinks();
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

                <div class="zz-cd-kpi is-primary is-cod">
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

            <div class="zz-cd-mid">
                <x-filament::section
                    icon="heroicon-o-chart-pie"
                    :heading="__('Delivery Performance')"
                    :description="__('Success vs. returns, by courier')"
                    class="zz-cd-performance-card"
                >
                    @if ($balances->isNotEmpty())
                        <div class="zz-cd-balances">
                            <div class="zz-cd-balances-head">
                                <span>{{ __('Courier Balances') }}</span>
                            </div>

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
                        </div>
                    @endif

                    @forelse ($performance as $row)
                        @php
                            $successWidth = max(0, min(100, (float) $row->success_rate));
                            $returnWidth = max(0, min(100, (float) $row->return_rate));
                            $returnRate = (float) $row->return_rate;
                        @endphp

                        <div class="zz-cd-perf">
                            <span
                                class="zz-cd-perf-ring"
                                style="--rate: {{ $successWidth }}"
                                role="img"
                                aria-label="{{ __('Success Rate') }}: {{ $row->success_rate }}%"
                            >
                                <b>{{ $row->success_rate }}<span>%</span></b>
                            </span>

                            <div class="zz-cd-perf-main">
                                <div class="zz-cd-perf-head">
                                    <div class="zz-cd-perf-id">
                                        <b>{{ $row->name }}</b>
                                        <span>
                                            {{ __(\App\Models\CourierProvider::DRIVERS[$row->driver] ?? $row->driver) }}
                                            · {{ $number((int) $row->total) }} {{ __('Bookings') }}
                                        </span>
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

                                <div class="zz-cd-perf-meter">
                                    <div class="zz-cd-perf-track" aria-hidden="true">
                                        <i class="is-ok" style="width: {{ $successWidth }}%"></i>
                                        <i class="is-bad" style="width: {{ $returnWidth }}%"></i>
                                    </div>

                                    <span class="zz-cd-perf-chip {{ $returnRate > 0 ? 'is-bad' : 'is-ok' }}">
                                        {{ $returnRate > 0 ? $row->return_rate.'% '.__('Returns') : __('No returns') }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="zz-cd-empty">{{ __('No bookings yet.') }}</p>
                    @endforelse
                </x-filament::section>

                <x-filament::section
                    icon="heroicon-o-squares-2x2"
                    :heading="__('Manage')"
                    class="zz-cd-manage"
                >
                    <div class="zz-cd-mlist">
                        @foreach ($quickLinks as $link)
                            <a href="{{ $link['url'] }}" class="zz-cd-mrow">
                                <span class="zz-cd-mico is-{{ $link['tone'] }}">
                                    <x-filament::icon :icon="$link['icon']" />
                                </span>
                                <span class="zz-cd-mlabel">{{ $link['label'] }}</span>
                                <b class="zz-cd-mvalue">{{ $link['value'] }}</b>
                                <x-filament::icon icon="heroicon-o-chevron-right" class="zz-cd-mchev" />
                            </a>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>

            <x-filament::section
                icon="heroicon-o-list-bullet"
                :heading="__('Booking Status Summary')"
                class="zz-cd-status-card"
            >
                <x-slot name="afterHeader">
                    <x-info-tip :text="__('Click a card to see those bookings.')" />
                </x-slot>

                <div class="zz-cd-status-grid">
                    @foreach ($statusDefinitions as $statusKey => $statusDefinition)
                        @php
                            [$statusTint, $statusTintHover] = \App\Filament\Pages\CourierMerchantDashboard::statCardTint($statusDefinition['color']);
                        @endphp

                        <button
                            type="button"
                            wire:click="mountAction('bookingStatus', { key: '{{ $statusKey }}' })"
                            class="zz-cd-status {{ $statusKey === 'all' ? 'is-all' : '' }} is-{{ $statusDefinition['color'] }} {{ $statusTint }} {{ $statusTintHover }}"
                        >
                            <span class="zz-cd-status-icon"><x-filament::icon :icon="$statusDefinition['icon']" /></span>
                            <span class="zz-cd-status-label">{{ $statusDefinition['label'] }}</span>
                            <b class="zz-cd-status-count">{{ $number($counts[$statusKey] ?? 0) }}</b>
                        </button>
                    @endforeach
                </div>
            </x-filament::section>

            <div class="zz-cd-recents">
                <x-filament::section
                    icon="heroicon-o-arrow-uturn-left"
                    :heading="__('Recent Returns')"
                    class="zz-cd-returns-card"
                >
                    <x-slot name="afterHeader">
                        <a href="{{ \App\Filament\Resources\CourierReturns\CourierReturnResource::getUrl() }}" class="zz-cd-viewall">
                            {{ __('View all') }}
                        </a>
                    </x-slot>

                    @if ($recentReturns->isEmpty())
                        <p class="zz-cd-empty">{{ __('No return requests yet.') }}</p>
                    @else
                        <div class="zz-cd-cards">
                            @foreach ($recentReturns as $return)
                                @include('filament.courier.returns-card', ['record' => $return])
                            @endforeach
                        </div>
                    @endif
                </x-filament::section>

                <x-filament::section
                    icon="heroicon-o-truck"
                    :heading="__('Recent Consignments')"
                    class="zz-cd-consignments-card"
                >
                    <x-slot name="afterHeader">
                        <a href="{{ \App\Filament\Resources\CourierBookings\CourierBookingResource::getUrl() }}" class="zz-cd-viewall">
                            {{ __('View all') }}
                        </a>
                    </x-slot>

                    @if ($recentConsignments->isEmpty())
                        <p class="zz-cd-empty">{{ __('No consignments yet') }}</p>
                    @else
                        <div class="zz-cd-cards">
                            @foreach ($recentConsignments as $booking)
                                @include('filament.courier.dashboard-booking-card', ['record' => $booking])
                            @endforeach
                        </div>
                    @endif
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
