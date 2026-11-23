<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to manage its Video Generation governance.') }}
            </p>
        </x-filament::section>
    @else
        @php($usage = $this->usage())

        <div class="zz-video-governance">
            <div class="zz-video-governance-form-col">
                <form wire:submit="save" id="video-governance-form">
                    {{ $this->form }}
                </form>

                <div class="zz-video-governance-footer">
                    <x-filament::button
                        wire:click="save"
                        wire:loading.attr="disabled"
                        wire:target="save"
                        icon="heroicon-o-check"
                        class="zz-video-governance-save"
                    >
                        {{ __('Save') }}
                    </x-filament::button>
                </div>
            </div>

            <aside class="zz-video-governance-usage">
                <div class="zz-video-governance-usage-head">
                    <div>
                        <p class="zz-video-governance-eyebrow">{{ __('AI Tools') }} / {{ __('Usage') }}</p>
                        <h2>{{ __('This month\'s usage') }}</h2>
                    </div>
                    <x-filament::icon icon="heroicon-o-banknotes" />
                </div>

                <div class="zz-video-governance-kpis">
                    <div class="zz-video-governance-kpi">
                        <span>{{ __('Videos generated') }}</span>
                        <b>{{ \App\Support\BanglaDigits::numberFormat($usage['videos']) }}</b>
                    </div>
                    <div class="zz-video-governance-kpi">
                        <span>{{ __('Estimated spend') }}</span>
                        <b>{{ \App\Support\BanglaDigits::numberFormat($usage['cost'], 2) }}</b>
                    </div>
                </div>

                <p class="zz-video-governance-note">
                    {{ __('Calendar month to date. Estimated cost uses each provider profile\'s admin-set approximate cost per video.') }}
                </p>

                <div class="zz-video-governance-breakdowns">
                    @foreach ([
                        ['rows' => $usage['by_user'], 'heading' => __('By person'), 'column' => __('Person'), 'key' => 'name', 'icon' => 'heroicon-o-user'],
                        ['rows' => $usage['by_provider'], 'heading' => __('By provider'), 'column' => __('Provider'), 'key' => 'label', 'icon' => 'heroicon-o-server'],
                    ] as $table)
                        <section class="zz-video-governance-breakdown">
                            <h3><x-filament::icon :icon="$table['icon']" />{{ $table['heading'] }}</h3>

                            @if (empty($table['rows']))
                                <p class="zz-video-governance-empty">{{ __('No videos yet this month.') }}</p>
                            @else
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{{ $table['column'] }}</th>
                                            <th>{{ __('Videos') }}</th>
                                            <th>{{ __('Est. cost') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($table['rows'] as $row)
                                            <tr>
                                                <td>{{ $row[$table['key']] }}</td>
                                                <td>{{ \App\Support\BanglaDigits::numberFormat($row['videos']) }}</td>
                                                <td>{{ \App\Support\BanglaDigits::numberFormat($row['cost'], 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </section>
                    @endforeach
                </div>
            </aside>
        </div>
    @endif
</x-filament-panels::page>
