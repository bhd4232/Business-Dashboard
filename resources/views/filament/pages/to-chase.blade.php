<x-filament-panels::page class="zz-chase-page">
    @php
        $rows = $this->rows();
        $labels = \App\Services\Crm\ToChaseService::SOURCES;
        $initials = function (?string $name): string {
            $name = trim((string) $name);
            if ($name === '') {
                return '?';
            }
            $parts = preg_split('/\s+/', $name) ?: [];

            return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
        };
    @endphp

    <div class="zz-chase-desk">
        <x-filament::section
            class="zz-chase-filter-card"
            icon="heroicon-o-funnel"
            :heading="\App\Support\InfoTip::heading(__('Filters'), __('Anyone who ordered after their last sign of interest is left out. Someone you marked as contacted comes back only if they show interest again.'))"
            compact
        >
            <div class="zz-chase-filter-grid">
                <label class="zz-chase-field" for="chase-days">
                    <span>{{ __('Looking back') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="chase-days" wire:model.live="days">
                            @foreach (\App\Services\Crm\ToChaseService::DAY_CHOICES as $choice)
                                <option value="{{ $choice }}">{{ __(':days days', ['days' => $choice]) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>

                <div class="zz-chase-show">
                    <span class="zz-chase-label">{{ __('Show') }}</span>
                    <div class="zz-chase-checks">
                        @foreach ($labels as $key => $label)
                            <label class="zz-chase-check">
                                <x-filament::input.checkbox wire:model.live="sources" value="{{ $key }}" />
                                <span>{{ __($label) }}</span>
                            </label>
                        @endforeach
                        <label class="zz-chase-check">
                            <x-filament::input.checkbox wire:model.live="includeContacted" />
                            <span>{{ __('Include people already contacted') }}</span>
                        </label>
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section
            class="zz-chase-list-card"
            icon="heroicon-o-phone-arrow-up-right"
            :heading="__(':count to chase', ['count' => $rows->count()])"
            compact
        >
            @if ($rows->isEmpty())
                <x-filament::empty-state
                    compact
                    icon="heroicon-o-check-circle"
                    :heading="__('Nobody to chase right now.')"
                />
            @else
                <div class="zz-chase-list">
                    @foreach ($rows as $row)
                        <div class="zz-chase-row" wire:key="chase-{{ $row['phone'] }}">
                            <div class="zz-chase-person">
                                <span class="zz-chase-avatar" aria-hidden="true">{{ $initials($row['name']) }}</span>
                                <div class="zz-chase-identity">
                                    <div class="zz-chase-name">
                                        <b>{{ $row['name'] ?: __('No name') }}</b>
                                        <span>{{ $row['phone'] }}</span>
                                    </div>
                                    <div class="zz-chase-sources">
                                        @foreach ($row['sources'] as $source)
                                            <span class="zz-chase-source is-{{ $source }}">{{ __($labels[$source] ?? $source) }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            <div class="zz-chase-context">
                                <span>{{ $row['last_at']->diffForHumans() }}</span>
                                @if ($row['detail'])
                                    <span>· {{ $row['detail'] }}</span>
                                @endif
                                @if ($row['contacted_at'])
                                    <span class="zz-chase-contacted">{{ __('Contacted :when', ['when' => $row['contacted_at']->diffForHumans()]) }}</span>
                                @endif
                            </div>

                            <div class="zz-chase-actions">
                                <x-filament::button tag="a" href="tel:+{{ $row['phone'] }}" size="sm" color="gray" outlined icon="heroicon-m-phone">
                                    {{ __('Call') }}
                                </x-filament::button>
                                <x-filament::button tag="a" href="https://wa.me/{{ $row['phone'] }}" target="_blank" rel="noopener" size="sm" color="gray" outlined icon="heroicon-m-chat-bubble-left-right">
                                    WhatsApp
                                </x-filament::button>
                                @if ($this->canManage())
                                    <span class="zz-chase-contact-action">
                                        @if ($row['contacted_at'] && $row['contacted_at']->greaterThanOrEqualTo($row['last_at']))
                                            <x-filament::button size="sm" color="gray" wire:click="undoContacted('{{ $row['phone'] }}')">
                                                {{ __('Undo') }}
                                            </x-filament::button>
                                        @else
                                            <x-filament::button size="sm" wire:click="markContacted('{{ $row['phone'] }}')">
                                                {{ __('Mark contacted') }}
                                            </x-filament::button>
                                        @endif
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
