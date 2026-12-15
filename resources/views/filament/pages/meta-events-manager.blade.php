<x-filament-panels::page>
    @php
        $sendLog = $this->sendLogRows();
        $pixelConfigured = $this->pixelOptions() !== [];
    @endphp

    @if ($this->accounts()->isEmpty())
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <p class="text-sm">
                {{ __('No Meta Ads accounts configured yet. Add one on') }}
                <a href="{{ \App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource::getUrl() }}" class="underline font-medium">
                    {{ __('Ads') }} &rarr; {{ __('Ad Accounts') }}
                </a>
                {{ __('first.') }}
            </p>
        </x-filament::section>
    @else
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="w-full max-w-4xl">
                {{ $this->form }}
            </div>
        </div>

        <x-filament::section icon="heroicon-o-signal" heading="{{ __('Pixel Health') }}">
            @if (! $pixelConfigured)
                <div class="zz-pixel-empty">
                    <x-filament::icon icon="heroicon-o-information-circle" class="zz-pixel-empty-icon" />
                    <div>
                        <strong>{{ __('No Pixel/Dataset configured yet') }}</strong>
                        <p>
                            @if (\App\Filament\Pages\Integrations::canAccess())
                                {{ __('Set one up on') }}
                                <a href="{{ \App\Filament\Pages\Integrations::getUrl() }}" class="underline font-medium">
                                    {{ __('Settings') }} &rarr; {{ __('Integrations') }}
                                </a>
                                {{ __('to see Pixel Health here. Audiences below still work without one.') }}
                            @else
                                {{ __('Ask a settings manager to set up a Pixel/Dataset to see Pixel Health here. Audiences below still work without one.') }}
                            @endif
                        </p>
                    </div>
                </div>
            @elseif ($this->pixelHealthError)
                <div class="zz-pixel-error" role="alert">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-pixel-error-icon" />
                    <span>{{ $this->pixelHealthError }}</span>
                </div>
            @else
                @if ($this->pixelIdentity)
                    <div class="zz-pixel-identity">
                        <div class="zz-pixel-identity-fact">
                            <span>{{ __('Name') }}</span>
                            <b>{{ $this->pixelIdentity['name'] ?? '-' }}</b>
                        </div>
                        <div class="zz-pixel-identity-fact">
                            <span>{{ __('Created') }}</span>
                            <b>{{ $this->pixelIdentity['creation_time'] ?? '-' }}</b>
                        </div>
                        <div class="zz-pixel-identity-fact">
                            <span>{{ __('Last Fired') }}</span>
                            <b>{{ $this->pixelIdentity['last_fired_time'] ?? __('never') }}</b>
                        </div>
                        <div class="zz-pixel-identity-fact">
                            <span>{{ __('Status') }}</span>
                            <x-filament::badge :color="($this->pixelIdentity['is_unavailable'] ?? false) ? 'danger' : 'success'">
                                {{ ($this->pixelIdentity['is_unavailable'] ?? false) ? __('Unavailable') : __('Active') }}
                            </x-filament::badge>
                        </div>
                    </div>
                @endif

                <div class="zz-pixel-panels">
                    <div class="zz-pixel-panel">
                        <h4>{{ __('What Meta recorded') }}</h4>
                        @if ($this->pixelStatsNotice)
                            <p class="zz-pixel-panel-note">{{ $this->pixelStatsNotice }}</p>
                        @elseif ($this->pixelEventStatsRows)
                            <table class="zz-pixel-table">
                                <tbody>
                                    @foreach ($this->pixelEventStatsRows as $row)
                                        <tr>
                                            <td>{{ $row['event'] }}</td>
                                            <td>{{ \App\Support\BanglaDigits::numberFormat($row['count']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <p class="zz-pixel-panel-note">-</p>
                        @endif
                    </div>

                    <div class="zz-pixel-panel">
                        <h4>{{ __('What we attempted to send') }}</h4>
                        @if ($sendLog->isEmpty())
                            {{-- info-tip:keep (empty state) --}}
                            <p class="zz-pixel-panel-note">{{ __('No local delivery attempts in this window.') }}</p>
                        @else
                            <table class="zz-pixel-table">
                                <tbody>
                                    @foreach ($sendLog as $row)
                                        <tr>
                                            <td>{{ $row->event_name }}</td>
                                            <td>
                                                <x-filament::badge :color="match ($row->status) {
                                                    'sent' => 'success',
                                                    'failed' => 'danger',
                                                    default => 'warning',
                                                }">
                                                    {{ __(ucfirst($row->status)) }}
                                                </x-filament::badge>
                                            </td>
                                            <td>{{ \App\Support\BanglaDigits::numberFormat($row->total) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{ $this->table }}
    @endif
</x-filament-panels::page>
