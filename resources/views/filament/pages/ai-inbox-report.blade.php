<x-filament-panels::page class="zz-air-page">
    @php
        $report = $this->report();
        $cards = [
            ['label' => __('Chats with customer messages'), 'value' => \App\Support\BanglaDigits::numberFormat($report['chats']), 'hint' => null],
            ['label' => __('Handled by the AI alone'), 'value' => $report['ai_only_percent'] === null ? '—' : \App\Support\BanglaDigits::number($report['ai_only_percent']).'%', 'hint' => __(':count chats', ['count' => \App\Support\BanglaDigits::numberFormat($report['ai_only'])])],
            ['label' => __('AI replies'), 'value' => \App\Support\BanglaDigits::numberFormat($report['ai_replies']), 'hint' => __(':count team replies', ['count' => \App\Support\BanglaDigits::numberFormat($report['staff_replies'])])],
            ['label' => __('AI handed over'), 'value' => \App\Support\BanglaDigits::numberFormat($report['handoffs']), 'hint' => __(':count taken over by the team', ['count' => \App\Support\BanglaDigits::numberFormat($report['takeovers'])])],
            ['label' => __('Back to AI on its own'), 'value' => \App\Support\BanglaDigits::numberFormat($report['auto_returns']), 'hint' => null],
            ['label' => __('Average first reply'), 'value' => $this->minutes($report['avg_response_minutes']), 'hint' => __('Median :time', ['time' => $this->minutes($report['median_response_minutes'])])],
            ['label' => __('Late'), 'value' => $report['late_percent'] === null ? '—' : \App\Support\BanglaDigits::number($report['late_percent']).'%', 'hint' => $report['late_percent'] === null ? __('No reply target set') : __(':count chats', ['count' => \App\Support\BanglaDigits::numberFormat($report['late'])])],
            ['label' => __('Never answered'), 'value' => \App\Support\BanglaDigits::numberFormat($report['never_answered']), 'hint' => null],
            ['label' => __('Waiting now'), 'value' => \App\Support\BanglaDigits::numberFormat($report['waiting_now']), 'hint' => $report['longest_wait_minutes'] === null ? null : __('Longest :time', ['time' => $this->minutes($report['longest_wait_minutes'])])],
        ];
    @endphp

    <div class="zz-air">
        <div class="zz-air-periods" aria-label="{{ __('Report period') }}">
            @foreach ($this->periods() as $key => $label)
                <x-filament::button
                    size="sm"
                    :color="$period === (string) $key ? 'primary' : 'gray'"
                    :outlined="$period !== (string) $key"
                    wire:click="setPeriod('{{ $key }}')"
                    wire:key="ai-report-period-{{ $key }}"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="zz-air-kpis">
            @foreach ($cards as $card)
                <div class="zz-air-kpi" wire:key="ai-report-card-{{ $loop->index }}">
                    <span>{{ $card['label'] }}</span>
                    <b>{{ $card['value'] }}</b>
                    @if ($card['hint'])
                        <small>{{ $card['hint'] }}</small>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="zz-air-panels">
            <x-filament::section
                class="zz-air-card"
                icon="heroicon-o-arrow-right-circle"
                :heading="__('Why the AI handed over')"
                compact
            >
                @forelse ($report['reasons'] as $row)
                    <div class="zz-air-list-row" wire:key="ai-report-reason-{{ $row['reason'] }}">
                        <span>{{ $this->reasonLabel($row['reason']) }}</span>
                        <b>{{ \App\Support\BanglaDigits::numberFormat($row['total']) }}</b>
                    </div>
                @empty
                    <x-filament::empty-state
                        compact
                        icon="heroicon-o-check-circle"
                        :heading="__('The AI did not hand over any chat in this period.')"
                    />
                @endforelse
            </x-filament::section>

            <x-filament::section
                class="zz-air-card zz-air-channels-card"
                icon="heroicon-o-signal"
                :heading="\App\Support\InfoTip::heading(__('By channel'), __('First reply time counts from the moment the AI handed the chat over until a person first answered it.'))"
                compact
            >
                @if ($report['channels']->isEmpty())
                    <x-filament::empty-state
                        compact
                        icon="heroicon-o-chat-bubble-left-right"
                        :heading="__('No customer messages in this period.')"
                    />
                @else
                    <div class="zz-air-channel-table-wrap">
                        <table class="zz-air-channel-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Channel') }}</th>
                                    <th>{{ __('Chats') }}</th>
                                    <th>{{ __('Handed over') }}</th>
                                    <th>{{ __('Average first reply') }}</th>
                                    <th>{{ __('Late') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['channels'] as $row)
                                    <tr wire:key="ai-report-channel-{{ $loop->index }}">
                                        <td>
                                            <b>{{ $row['name'] }}</b>
                                            <span>{{ $this->providerLabel($row['provider']) }}</span>
                                        </td>
                                        <td>{{ \App\Support\BanglaDigits::numberFormat($row['chats']) }}</td>
                                        <td>{{ \App\Support\BanglaDigits::numberFormat($row['handoffs']) }}</td>
                                        <td>{{ $this->minutes($row['avg_response_minutes']) }}</td>
                                        <td>{{ \App\Support\BanglaDigits::numberFormat($row['late']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="zz-air-channel-cards">
                        @foreach ($report['channels'] as $row)
                            <div class="zz-air-channel-card" wire:key="ai-report-channel-card-{{ $loop->index }}">
                                <div class="zz-air-channel-head">
                                    <b>{{ $row['name'] }}</b>
                                    <span>{{ $this->providerLabel($row['provider']) }}</span>
                                </div>
                                <dl>
                                    <div><dt>{{ __('Chats') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($row['chats']) }}</dd></div>
                                    <div><dt>{{ __('Handed over') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($row['handoffs']) }}</dd></div>
                                    <div><dt>{{ __('Average first reply') }}</dt><dd>{{ $this->minutes($row['avg_response_minutes']) }}</dd></div>
                                    <div><dt>{{ __('Late') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($row['late']) }}</dd></div>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
