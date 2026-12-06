<x-filament-panels::page>
    @php($cards = $this->toolCards())

    @if ($cards === [])
        <x-filament::section>
            {{-- info-tip:keep (empty state) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('No AI tools are available for your role yet. Ask an administrator to grant an "AI Tools" permission.') }}
            </p>
        </x-filament::section>
    @else
        <div class="zz-ai-tools">
            <div class="zz-ai-tools-grid">
                @foreach ($cards as $card)
                    @if ($card['url'])
                        <a href="{{ $card['url'] }}" wire:navigate class="zz-ai-tool-card">
                    @else
                        <div class="zz-ai-tool-card zz-ai-tool-card-soon">
                    @endif
                            <span class="zz-ai-tool-icon">
                                <x-filament::icon :icon="$card['icon']" />
                            </span>

                            <span class="zz-ai-tool-copy">
                                <span class="zz-ai-tool-title">
                                    <b>{{ $card['label'] }}</b>
                                    @unless ($card['available'])
                                        <x-filament::badge color="gray" size="sm">{{ __('Coming soon') }}</x-filament::badge>
                                    @endunless
                                </span>
                                <span class="zz-ai-tool-description">{{ $card['description'] }}</span>
                            </span>

                            @if ($card['url'])
                                <x-filament::icon icon="heroicon-o-chevron-right" class="zz-ai-tool-chevron" />
                            @endif
                    @if ($card['url'])
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif
</x-filament-panels::page>
