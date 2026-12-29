<x-filament-panels::page>
    <div class="space-y-6">
        @php
            $providers = $this->providers();
        @endphp

        @if ($providers->isEmpty())
            <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
                <p class="text-sm">
                    {{ __('No courier providers configured for this company yet. Add one on') }}
                    <a href="{{ \App\Filament\Resources\CourierProviders\CourierProviderResource::getUrl() }}" class="underline font-medium">
                        {{ __('Settings → Delivery, resellers, investors → Providers') }}
                    </a>
                    {{ __('to enable balance, consignment, return, and payment data here.') }}
                </p>
            </x-filament::section>
        @elseif ($this->hasMultipleActiveProviders())
            <div>
                {{ $this->form }}
            </div>
        @endif

        <div>
            <h2 class="text-base font-semibold mb-3">{{ __('Booking Status Summary') }} <x-info-tip :text="__('Click a card to see those bookings.')" /></h2>

            @php
                $statusCounts = $this->statusCounts();
            @endphp

            {{-- Filament's own stat-card CSS classes on a <button>: a Stat's ->url() only supports plain
                 navigation, not a wire:click modal action. --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                @foreach ($this->statusCardDefinitions() as $statusKey => $statusDefinition)
                    {{-- The rare states only take a card when something is in them. --}}
                    @continue(in_array($statusKey, ['partial_delivered', 'cancelled', 'failed'], true) && ($statusCounts[$statusKey] ?? 0) === 0)

                    @php
                        [$statusTint, $statusTintHover] = \App\Filament\Pages\CourierMerchantDashboard::statCardTint($statusDefinition['color']);
                    @endphp
                    <button
                        type="button"
                        wire:click="mountAction('bookingStatus', { key: '{{ $statusKey }}' })"
                        class="fi-wi-stats-overview-stat text-left transition {{ $statusTint }} {{ $statusTintHover }}"
                    >
                        <div class="fi-wi-stats-overview-stat-content">
                            <div class="fi-wi-stats-overview-stat-label-ctn">
                                <x-filament::icon :icon="$statusDefinition['icon']" class="h-5 w-5 shrink-0" />
                                <span class="fi-wi-stats-overview-stat-label">{{ $statusDefinition['label'] }}</span>
                            </div>
                            <div class="fi-wi-stats-overview-stat-value">{{ \App\Support\BanglaDigits::numberFormat($statusCounts[$statusKey] ?? 0) }}</div>
                        </div>
                    </button>
                @endforeach
            </div>
        </div>

        @php
            $balances = $this->balances();
        @endphp

        @if ($providers->isNotEmpty())
        <div @class(['grid gap-6', 'md:grid-cols-2' => $balances->isNotEmpty()])>
            @if ($balances->isNotEmpty())
            <x-filament::section
                icon="heroicon-o-banknotes"
                :heading="$this->selectedProviderId() ? __('Balance') : __('Courier Balances')"
            >
                @foreach ($balances as $row)
                    <div class="flex items-start justify-between gap-4 {{ ! $loop->first ? 'mt-4 pt-4 border-t border-gray-200 dark:border-white/10' : '' }}">
                        <div>
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $row['provider']->name }}</p>

                            @if (! $row['supported'])
                                {{-- info-tip:keep (status of this courier) --}}
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('This courier doesn\'t expose a balance check.') }}
                                </p>
                            @elseif ($row['amount'] !== null)
                                <p class="mt-1 text-3xl font-semibold tracking-tight">{{ \App\Support\MoneyFormatter::screenCurrency($row['amount']) }}</p>
                            @else
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $row['error'] ?? __('Balance unavailable.') }}
                                </p>
                            @endif
                        </div>

                        @if ($row['supported'])
                            <x-filament::icon-button
                                icon="heroicon-o-arrow-path"
                                :label="__('Refresh :name balance', ['name' => $row['provider']->name])"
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
            >
                @forelse ($this->performance() as $row)
                    <div class="{{ ! $loop->first ? 'mt-4 pt-4 border-t border-gray-200 dark:border-white/10' : '' }}">
                        @unless ($this->selectedProviderId())
                            <p class="mb-2 text-sm font-medium">
                                {{ $row->name }}
                                <span class="text-gray-400 dark:text-gray-500 font-normal">({{ __(\App\Models\CourierProvider::DRIVERS[$row->driver] ?? $row->driver) }})</span>
                            </p>
                        @endunless

                        <div class="grid grid-cols-3 gap-4 text-sm">
                            <div>
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Total Bookings') }}</p>
                                <p class="font-semibold text-base">{{ \App\Support\BanglaDigits::numberFormat($row->total) }}</p>
                            </div>
                            <div>
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Success Rate') }}</p>
                                <p class="font-semibold text-base text-success-600 dark:text-success-400">{{ \App\Support\BanglaDigits::localize((string) $row->success_rate) }}%</p>
                            </div>
                            <div>
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Return Rate') }}</p>
                                <p class="font-semibold text-base text-danger-600 dark:text-danger-400">{{ \App\Support\BanglaDigits::localize((string) $row->return_rate) }}%</p>
                            </div>
                            <div>
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Delivered COD') }}</p>
                                <p class="font-semibold text-base">{{ \App\Support\MoneyFormatter::screenCurrency((float) $row->delivered_cod) }}</p>
                            </div>
                            <div>
                                <p class="text-gray-500 dark:text-gray-400">{{ __('Margin') }}</p>
                                <p class="font-semibold text-base">
                                    @if ($row->total_margin !== null)
                                        {{ \App\Support\MoneyFormatter::screenCurrency((float) $row->total_margin) }}
                                    @else
                                        &mdash;
                                    @endif
                                </p>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No bookings yet.') }}</p>
                @endforelse
            </x-filament::section>
        </div>
        @endif

        @php
            $recentReturns = $this->recentReturns();
        @endphp

        @if ($recentReturns->isNotEmpty())
        <x-filament::section icon="heroicon-o-arrow-uturn-left" :heading="__('Recent Returns')">
            <x-slot name="afterHeader">
                <a href="{{ \App\Filament\Resources\CourierReturns\CourierReturnResource::getUrl() }}" class="text-sm underline text-gray-500 dark:text-gray-400">
                    {{ __('View all') }}
                </a>
            </x-slot>

                <div class="hidden overflow-x-auto md:block">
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
                                    <td class="py-1.5">{{ $return->requested_at?->localFormat('d M Y, h:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-gray-100 md:hidden dark:divide-white/5">
                    @foreach ($recentReturns as $return)
                        <div class="py-2 first:pt-0 last:pb-0">
                            <x-record-card :title="$return->booking?->order?->order_number ?? '-'" :sub="($return->booking?->tracking_id ?? '-') . ' · ' . ($return->provider?->name ?? '-')">
                                <x-slot:aside>
                                    <x-filament::badge>{{ __(\App\Support\Lang::map(\App\Models\CourierReturn::STATUSES)[$return->status] ?? $return->status) }}</x-filament::badge>
                                </x-slot:aside>
                                <div class="zz-rcard-note">{{ $return->reason ?? '' }} {{ $return->requested_at?->localFormat('d M Y, h:i A') }}</div>
                            </x-record-card>
                        </div>
                    @endforeach
                </div>
        </x-filament::section>
        @endif

        {{ $this->table }}
    </div>
</x-filament-panels::page>
