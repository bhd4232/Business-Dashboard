<x-filament-panels::page>
    <div class="zz-pv zz-atlas">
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
                $courierCount = $performance->count();
            @endphp

            @if ($this->hasMultipleActiveProviders())
                <div class="zz-atlas-filter">
                    {{ $this->form }}
                </div>
            @endif

            <section class="zz-atlas-hero" aria-labelledby="zz-atlas-pulse-heading">
                <div class="zz-atlas-pulse">
                    <div class="zz-atlas-hero-top">
                        <span class="zz-atlas-eyebrow"><i></i>{{ __('Operations Pulse') }}</span>
                        <h2 id="zz-atlas-pulse-heading" class="sr-only">{{ __('Booking Status Summary') }}</h2>
                        <x-info-tip :text="__('Click a status to see its bookings.')" />
                    </div>

                    <div class="zz-atlas-figure">
                        <button
                            type="button"
                            class="zz-atlas-total"
                            wire:click="mountAction('bookingStatus', { key: 'all' })"
                            title="{{ __('All Bookings') }}"
                            aria-label="{{ __('All Bookings') }}: {{ $number($counts['all']) }}"
                        >
                            <b>{{ $number($counts['all']) }}</b>
                            <span>
                                {{ __('Consignments') }}<br>
                                {{ $courierCount === 1
                                    ? __('across :count courier', ['count' => $number($courierCount)])
                                    : __('across :count couriers', ['count' => $number($courierCount)]) }}
                            </span>
                        </button>
                    </div>

                    <div class="zz-atlas-pipe" aria-hidden="true">
                        @foreach ($statusDefinitions as $statusKey => $statusDefinition)
                            @continue($statusKey === 'all')
                            @php $statusCount = (int) ($counts[$statusKey] ?? 0); @endphp
                            @if ($statusCount > 0)
                                <i
                                    class="is-{{ $statusKey }}"
                                    style="width: {{ round(($statusCount / max(1, (int) $counts['all'])) * 100, 3) }}%"
                                ></i>
                            @endif
                        @endforeach
                    </div>

                    <div class="zz-atlas-legend">
                        @foreach ($statusDefinitions as $statusKey => $statusDefinition)
                            @continue($statusKey === 'all')
                            <button
                                type="button"
                                class="zz-atlas-leg is-{{ $statusKey }}"
                                wire:click="mountAction('bookingStatus', { key: '{{ $statusKey }}' })"
                                title="{{ $statusDefinition['description'] }}"
                            >
                                <i></i>
                                <span>{{ $statusDefinition['label'] }}</span>
                                <b>{{ $number((int) ($counts[$statusKey] ?? 0)) }}</b>
                            </button>
                        @endforeach
                    </div>

                </div>

                <div class="zz-atlas-money">
                    <span class="zz-atlas-money-eyebrow">{{ __('Delivered COD') }}</span>
                    <b class="zz-atlas-money-amount">{{ $money($summary['delivered_cod']) }}</b>
                    <span class="zz-atlas-money-note">{{ __('Cash collected on delivered parcels') }}</span>
                    <div class="zz-atlas-money-foot">
                        <div>
                            <span>{{ __('Margin') }}</span>
                            <b>{{ $summary['margin'] !== null ? $money((float) $summary['margin']) : '—' }}</b>
                        </div>
                        <x-filament::icon icon="heroicon-o-wallet" class="zz-atlas-money-icon" />
                    </div>
                </div>
            </section>

            <div class="zz-atlas-grid">
                <section class="zz-atlas-card zz-atlas-perf" aria-labelledby="zz-atlas-performance-heading">
                    <header class="zz-atlas-card-head">
                        <div>
                            <h2 id="zz-atlas-performance-heading">{{ __('Delivery performance') }}</h2>
                            <p>{{ __('Success rate and returns, by courier') }}</p>
                        </div>
                        <div class="zz-atlas-legend-key" aria-hidden="true">
                            <span><i class="is-ok"></i>{{ __('Success') }}</span>
                            <span><i class="is-bad"></i>{{ __('Returns') }}</span>
                        </div>
                    </header>

                    <div class="zz-atlas-table">
                        <div class="zz-atlas-table-head" aria-hidden="true">
                            <span>{{ __('Courier') }}</span>
                            <span class="is-end">{{ __('Bookings') }}</span>
                            <span>{{ __('Success') }}</span>
                            <span class="is-end">{{ __('Delivered COD') }}</span>
                            <span class="is-end">{{ __('Margin') }}</span>
                            <span class="is-end">{{ __('Returns') }}</span>
                            <span></span>
                        </div>

                        @forelse ($performance as $row)
                            @php
                                $initials = collect(explode(' ', (string) $row->name))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn (string $part): string => mb_substr($part, 0, 1))
                                    ->implode('');
                                $successWidth = max(0, min(100, (float) $row->success_rate));
                                $returnWidth = max(0, min(100, (float) $row->return_rate));
                            @endphp

                            <button
                                type="button"
                                class="zz-atlas-prow"
                                wire:click="mountAction('courierBookings', { provider: {{ $row->id }} })"
                                aria-label="{{ __('View bookings for :courier', ['courier' => $row->name]) }}"
                            >
                                <span class="zz-atlas-courier">
                                    <span class="zz-atlas-avatar">{{ $initials ?: '—' }}</span>
                                    <span class="zz-atlas-courier-copy">
                                        <b>{{ $row->name }}</b>
                                        <small>
                                            {{ __(\App\Models\CourierProvider::DRIVERS[$row->driver] ?? $row->driver) }}
                                            · {{ $number((int) $row->total) }} {{ __('Bookings') }}
                                        </small>
                                    </span>
                                    <x-filament::icon icon="heroicon-o-chevron-right" class="zz-atlas-mchev" />
                                </span>

                                <span class="zz-atlas-bookings is-end">
                                    <span class="zz-atlas-cell-label">{{ __('Bookings') }}</span>
                                    <span class="zz-atlas-num">{{ $number((int) $row->total) }}</span>
                                </span>

                                <span class="zz-atlas-success">
                                    <span class="zz-atlas-cell-label">{{ __('Success') }}</span>
                                    <b>{{ $row->success_rate }}<span>%</span></b>
                                    <span class="zz-atlas-sbar" aria-hidden="true">
                                        <i class="is-ok" style="width: {{ $successWidth }}%"></i>
                                        <i class="is-bad" style="width: {{ $returnWidth }}%"></i>
                                    </span>
                                </span>

                                <span class="zz-atlas-cod is-end">
                                    <span class="zz-atlas-cell-label">{{ __('Delivered COD') }}</span>
                                    <span class="zz-atlas-num">{{ $money((float) $row->delivered_cod) }}</span>
                                </span>

                                <span class="zz-atlas-margin is-end">
                                    <span class="zz-atlas-cell-label">{{ __('Margin') }}</span>
                                    <span class="zz-atlas-num">
                                        @if ($row->total_margin !== null)
                                            {{ $money((float) $row->total_margin) }}
                                        @else
                                            &mdash;
                                        @endif
                                    </span>
                                </span>

                                <span class="zz-atlas-returns">
                                    <span class="zz-atlas-chip {{ $returnWidth > 0 ? 'is-bad' : 'is-ok' }}">
                                        <i></i>{{ $returnWidth > 0 ? $row->return_rate.'%' : __('No returns') }}
                                    </span>
                                </span>

                                <span class="zz-atlas-pchev" aria-hidden="true">
                                    <x-filament::icon icon="heroicon-o-chevron-right" />
                                </span>
                            </button>
                        @empty
                            <p class="zz-atlas-empty">{{ __('No bookings yet.') }}</p>
                        @endforelse
                    </div>

                    <div class="zz-atlas-wallet">
                        <div class="zz-atlas-wallet-head">
                            <span>{{ __('Courier wallet') }}</span>
                            <a href="{{ \App\Filament\Resources\CourierProviders\CourierProviderResource::getUrl() }}">{{ __('Manage') }}</a>
                        </div>

                        @if ($balances->isEmpty())
                            <a class="zz-atlas-wallet-empty" href="{{ \App\Filament\Resources\CourierProviders\CourierProviderResource::getUrl() }}">
                                <span class="zz-atlas-wallet-icon"><x-filament::icon icon="heroicon-o-wallet" /></span>
                                <div>
                                    <b>{{ __('No balance check active') }}</b>
                                    <small>{{ __('Add a courier that exposes balance') }}</small>
                                </div>
                                <x-filament::icon icon="heroicon-o-chevron-right" class="zz-atlas-wallet-chev" />
                            </a>
                        @else
                            @foreach ($balances as $balance)
                                <div class="zz-atlas-wallet-row">
                                    <span class="zz-atlas-wallet-name">{{ $balance['provider']->name }}</span>

                                    @if (! $balance['supported'])
                                        <span class="zz-atlas-wallet-note">{{ __("This courier doesn't expose a balance check.") }}</span>
                                    @elseif ($balance['amount'] !== null)
                                        <b class="zz-atlas-wallet-amount">{{ $money((float) $balance['amount']) }}</b>
                                    @else
                                        <span class="zz-atlas-wallet-note">{{ $balance['error'] ?? __('Balance unavailable.') }}</span>
                                    @endif

                                    @if ($balance['supported'])
                                        <x-filament::icon-button
                                            icon="heroicon-o-arrow-path"
                                            :label="__('Refresh :courier balance', ['courier' => $balance['provider']->name])"
                                            wire:click="refreshBalance({{ $balance['provider']->id }})"
                                            class="zz-atlas-wallet-refresh"
                                        />
                                    @endif
                                </div>
                            @endforeach
                        @endif
                    </div>
                </section>

                <aside class="zz-atlas-card zz-atlas-desk" aria-labelledby="zz-atlas-desk-heading">
                    <header class="zz-atlas-card-head">
                        <div>
                            <h2 id="zz-atlas-desk-heading">{{ __('Desk') }}</h2>
                            <p>{{ __('Queues and shortcuts') }}</p>
                        </div>
                    </header>

                    <div class="zz-atlas-dlist">
                        <div class="zz-atlas-drail" aria-hidden="true">
                            <span>{{ __('Queue') }}</span>
                            <span>{{ __('Open') }}</span>
                        </div>
                        @foreach ($quickLinks as $link)
                            <a href="{{ $link['url'] }}" class="zz-atlas-drow">
                                <span class="zz-atlas-dico is-{{ $link['tone'] }}">
                                    <x-filament::icon :icon="$link['icon']" />
                                </span>
                                <span class="zz-atlas-dlabel">{{ $link['label'] }}</span>
                                <b class="zz-atlas-dcount">{{ $link['value'] }}</b>
                                <span class="zz-atlas-dchev" aria-hidden="true">
                                    <x-filament::icon icon="heroicon-o-chevron-right" />
                                </span>
                            </a>
                        @endforeach
                    </div>
                </aside>
            </div>

            <div class="zz-atlas-recents">
                <section class="zz-atlas-card zz-atlas-recent" aria-labelledby="zz-atlas-returns-heading">
                    <header class="zz-atlas-recent-head">
                        <div class="zz-atlas-recent-title">
                            <h2 id="zz-atlas-returns-heading">{{ __('Recent returns') }}</h2>
                            <span class="zz-atlas-count">{{ $recentReturns->count() }}</span>
                        </div>
                        <a href="{{ \App\Filament\Resources\CourierReturns\CourierReturnResource::getUrl() }}">
                            {{ __('View all') }}
                            <x-filament::icon icon="heroicon-o-arrow-up-right" />
                        </a>
                    </header>

                    @if ($recentReturns->isEmpty())
                        <p class="zz-atlas-empty">{{ __('No return requests yet.') }}</p>
                    @else
                        <div class="zz-atlas-rrail" aria-hidden="true">
                            <span>{{ __('Return') }}</span>
                            <span>{{ __('Status') }}</span>
                        </div>
                        @foreach ($recentReturns as $return)
                            @php
                                $returnBooking = $return->booking;
                                $returnStatus = __(\App\Support\Lang::map(\App\Models\CourierReturn::STATUSES)[$return->status] ?? str($return->status)->headline()->toString());
                                $returnTone = match ($return->status) {
                                    \App\Models\CourierReturn::STATUS_COMPLETED => 'ok',
                                    \App\Models\CourierReturn::STATUS_APPROVED => 'info',
                                    \App\Models\CourierReturn::STATUS_REJECTED => 'bad',
                                    default => 'warn',
                                };
                            @endphp
                            <button
                                type="button"
                                class="zz-atlas-rrow"
                                wire:click="mountAction('returnDetails', { return: {{ $return->id }} })"
                                aria-label="{{ __('Return details') }}: {{ $returnBooking?->tracking_id ?: __('No tracking ID') }}"
                            >
                                <span class="zz-atlas-record" aria-hidden="true">
                                    <x-filament::icon icon="heroicon-o-arrow-uturn-left" />
                                </span>
                                <span class="zz-atlas-rbody">
                                    <span class="zz-atlas-rtop">
                                        <span class="zz-atlas-rid">{{ $returnBooking?->tracking_id ?: __('No tracking ID') }}</span>
                                        <span class="zz-atlas-rright">
                                            <span class="zz-atlas-chip is-{{ $returnTone }}"><i></i>{{ $returnStatus }}</span>
                                        </span>
                                    </span>
                                    <span class="zz-atlas-rmeta">
                                        <span>{{ $returnBooking?->order?->order_number ?: __('No invoice') }}</span>
                                        <i class="zz-atlas-dot"></i>
                                        <span>{{ $return->provider?->name ?: __('No provider') }}</span>
                                        @if (filled($return->provider_reference))
                                            <i class="zz-atlas-dot"></i>
                                            <span>{{ $return->provider_reference }}</span>
                                        @endif
                                        <span class="zz-atlas-rdate">{{ $return->requested_at?->localFormat('d M Y, H:i') ?: '—' }}</span>
                                    </span>
                                    <span class="zz-atlas-rline">
                                        <span>{{ filled($return->reason) ? $return->reason : '—' }}</span>
                                    </span>
                                </span>
                                <span class="zz-atlas-rchev" aria-hidden="true"><x-filament::icon icon="heroicon-o-chevron-right" /></span>
                            </button>
                        @endforeach
                    @endif
                </section>

                <section class="zz-atlas-card zz-atlas-recent" aria-labelledby="zz-atlas-consignments-heading">
                    <header class="zz-atlas-recent-head">
                        <div class="zz-atlas-recent-title">
                            <h2 id="zz-atlas-consignments-heading">{{ __('Recent consignments') }}</h2>
                            <span class="zz-atlas-count">{{ $recentConsignments->count() }}</span>
                        </div>
                        <a href="{{ \App\Filament\Resources\CourierBookings\CourierBookingResource::getUrl() }}">
                            {{ __('View all') }}
                            <x-filament::icon icon="heroicon-o-arrow-up-right" />
                        </a>
                    </header>

                    @if ($recentConsignments->isEmpty())
                        <p class="zz-atlas-empty">{{ __('No consignments yet') }}</p>
                    @else
                        <div class="zz-atlas-rrail" aria-hidden="true">
                            <span>{{ __('Consignment') }}</span>
                            <span>{{ __('Status') }}</span>
                        </div>
                        @foreach ($recentConsignments as $booking)
                            @php
                                $bookingStatus = __(\App\Support\Lang::map(\App\Models\CourierBooking::STATUSES)[$booking->status] ?? str($booking->status)->headline()->toString());
                                $bookingTone = match ($booking->status) {
                                    \App\Models\CourierBooking::STATUS_DELIVERED, \App\Models\CourierBooking::STATUS_PARTIAL_DELIVERED => 'ok',
                                    \App\Models\CourierBooking::STATUS_RETURNED, \App\Models\CourierBooking::STATUS_CANCELLED, \App\Models\CourierBooking::STATUS_FAILED => 'bad',
                                    default => 'warn',
                                };
                            @endphp
                            <a
                                href="{{ \App\Filament\Resources\CourierBookings\CourierBookingResource::getUrl('view', ['record' => $booking]) }}"
                                class="zz-atlas-rrow"
                            >
                                <span class="zz-atlas-record" aria-hidden="true">
                                    <x-filament::icon icon="heroicon-o-cube" />
                                </span>
                                <span class="zz-atlas-rbody">
                                    <span class="zz-atlas-rtop">
                                        <span class="zz-atlas-rid">{{ $booking->tracking_id ?: __('No tracking ID') }}</span>
                                        <span class="zz-atlas-rright">
                                            <span class="zz-atlas-chip is-{{ $bookingTone }}"><i></i>{{ $bookingStatus }}</span>
                                        </span>
                                    </span>
                                    <span class="zz-atlas-rmeta">
                                        <span>{{ $booking->order?->order_number ?: __('No invoice') }}</span>
                                        <i class="zz-atlas-dot"></i>
                                        <span>{{ $booking->booked_at?->localFormat('d M Y') ?: '—' }}</span>
                                    </span>
                                    <span class="zz-atlas-rline">
                                        <span class="zz-atlas-rwho">
                                            <span>{{ $booking->recipient_name ?: '—' }}</span>
                                            @if ($booking->provider?->name)
                                                <i class="zz-atlas-dot" aria-hidden="true"></i>
                                                <span>{{ $booking->provider->name }}</span>
                                            @endif
                                        </span>
                                        <span class="zz-atlas-rcod"><span>{{ __('COD') }}</span> {{ $money((float) $booking->cod_amount) }}</span>
                                    </span>
                                </span>
                                <span class="zz-atlas-rchev" aria-hidden="true"><x-filament::icon icon="heroicon-o-chevron-right" /></span>
                            </a>
                        @endforeach
                    @endif
                </section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
