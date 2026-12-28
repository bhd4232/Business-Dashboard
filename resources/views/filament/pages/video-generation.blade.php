<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to use Video Generation.') }}
            </p>
        </x-filament::section>
    @else
        @php($generations = $this->recentGenerations())

        <div class="zz-video-gen-workspace">
            <div class="zz-video-gen-composer-col">
                <div class="zz-video-gen-form-card">
                    <x-filament::section
                        icon="heroicon-o-film"
                        :heading="\App\Support\InfoTip::heading(__('New video'), __('Pick a starting image and describe the motion you want. Generation runs in the background and can take a few minutes; results appear below.'))"
                    >
                        <form wire:submit="generate" id="video-generation-form">
                            {{ $this->form }}
                        </form>

                        <div class="zz-video-gen-form-actions">
                            @if ($this->promptEnhancerAvailable() && $this->selectedProviderUsesPrompt())
                                <x-filament::button
                                    wire:click="mountAction('enhancePrompt')"
                                    wire:loading.attr="disabled"
                                    color="gray"
                                    icon="heroicon-o-sparkles"
                                    size="sm"
                                >
                                    {{ __('Enhance') }}
                                </x-filament::button>
                            @endif

                            <span class="zz-video-gen-hint">{{ __('Background generation') }}</span>

                            <x-filament::button
                                wire:click="generate"
                                wire:loading.attr="disabled"
                                wire:target="generate"
                                icon="heroicon-o-sparkles"
                                :disabled="! $this->hasConfiguredProvider()"
                                class="zz-video-gen-generate"
                            >
                                {{ __('Generate') }}
                            </x-filament::button>
                        </div>
                    </x-filament::section>
                </div>

                @if (! $this->hasConfiguredProvider())
                    <div class="zz-video-gen-warning">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                        <span>{{ __('No video provider is configured yet. A super admin can add one on Settings → Integrations → Video Providers.') }}</span>
                    </div>
                @endif

                @php($remaining = $this->remainingMonthlyAllowance())
                @if (! is_null($remaining))
                    <div class="zz-video-gen-allowance">
                        <span>{{ __('Monthly allowance: :count video(s) left this month.', ['count' => $remaining]) }}</span>
                    </div>
                @endif
            </div>

            <div class="zz-video-gen-history-col">
                <div class="zz-video-gen-history-heading">
                    <h3>{{ __('Your recent generations') }}</h3>
                    <span>{{ \App\Support\BanglaDigits::localize((string) $generations->count()) }} {{ __('results') }}</span>
                </div>

                @forelse ($generations as $generation)
                    <div class="zz-video-gen-history-card">
                        <x-filament::section>
                            <div class="zz-video-gen-card-head">
                                <div class="zz-video-gen-card-title">
                                    <p class="zz-video-gen-prompt">{{ \Illuminate\Support\Str::limit($generation->prompt, 160) ?: '—' }}</p>
                                    <p class="zz-video-gen-meta">
                                        {{ __($generation->contextLabel()) }}
                                        &middot; {{ \App\Support\BanglaDigits::localize((string) $generation->aspect_ratio) }}
                                        &middot; {{ __($generation->durationLabel()) }}
                                        &middot; {{ $generation->provider_label ?: $generation->api_format }}
                                        &middot; {{ \App\Support\BanglaDigits::localize((string) $generation->created_at?->diffForHumans()) }}
                                    </p>
                                </div>

                                @php($status = $generation->status)
                                <x-filament::badge :color="match ($status) {
                                    \App\Models\GeneratedVideo::STATUS_COMPLETED => 'success',
                                    \App\Models\GeneratedVideo::STATUS_FAILED => 'danger',
                                    default => 'warning',
                                }">
                                    {{ __(\Illuminate\Support\Str::headline($status)) }}
                                </x-filament::badge>
                            </div>

                            @if ($status === \App\Models\GeneratedVideo::STATUS_FAILED)
                                <p class="zz-video-gen-error">
                                    {{ $generation->error_message ?: __('The video could not be generated.') }}
                                </p>
                            @elseif ($status !== \App\Models\GeneratedVideo::STATUS_COMPLETED)
                                <p class="zz-video-gen-pending">
                                    <x-filament::loading-indicator class="h-4 w-4" />
                                    @if ($generation->isPolling())
                                        {{ __('Checking on your video… (check :count)', ['count' => $generation->poll_attempts]) }}
                                    @else
                                        {{ __('Starting your video…') }}
                                    @endif
                                </p>
                            @else
                                @php($outputUrl = $generation->outputUrl())
                                <div class="zz-video-gen-result">
                                    @if ($outputUrl)
                                        <a href="{{ $outputUrl }}" target="_blank" rel="noopener" class="zz-video-gen-thumb" title="{{ __('Play video') }}">
                                            @if ($generation->thumbnailUrl())
                                                <img src="{{ $generation->thumbnailUrl() }}" alt="" loading="lazy" />
                                            @else
                                                <span class="zz-video-gen-thumb-placeholder"><x-filament::icon icon="heroicon-o-film" /></span>
                                            @endif
                                            <span class="zz-video-gen-play"><x-filament::icon icon="heroicon-s-play" /></span>
                                            <span class="zz-video-gen-duration">{{ __($generation->durationLabel()) }}</span>
                                        </a>
                                    @else
                                        <span class="zz-video-gen-thumb zz-video-gen-thumb-empty">
                                            <x-filament::icon icon="heroicon-o-film" />
                                        </span>
                                    @endif

                                    <div class="zz-video-gen-output-actions">
                                        @if ($outputUrl)
                                            <a href="{{ $outputUrl }}" download class="zz-video-gen-iconbtn" title="{{ __('Download') }}" aria-label="{{ __('Download') }}">
                                                <x-filament::icon icon="heroicon-o-arrow-down-tray" />
                                            </a>
                                        @endif
                                        @if ($generation->isAttachable())
                                            <button
                                                type="button"
                                                class="zz-video-gen-iconbtn"
                                                title="{{ __('Product') }}"
                                                aria-label="{{ __('Product') }}"
                                                wire:click="mountAction('attachToProduct', { generation: {{ $generation->id }} })"
                                            >
                                                <x-filament::icon icon="heroicon-o-shopping-bag" />
                                            </button>
                                            <button
                                                type="button"
                                                class="zz-video-gen-iconbtn"
                                                title="{{ __('Offer hero') }}"
                                                aria-label="{{ __('Offer hero') }}"
                                                wire:click="mountAction('attachToOffer', { generation: {{ $generation->id }} })"
                                            >
                                                <x-filament::icon icon="heroicon-o-rectangle-group" />
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                @if (in_array($generation->review_status, [\App\Models\GeneratedVideo::REVIEW_PENDING, \App\Models\GeneratedVideo::REVIEW_REJECTED], true))
                                    <div class="zz-video-gen-review">
                                        <x-filament::badge :color="$generation->review_status === \App\Models\GeneratedVideo::REVIEW_PENDING ? 'warning' : 'danger'" icon="heroicon-o-shield-check">
                                            {{ __($generation->reviewStatusLabel()) }}{{ $generation->review_status === \App\Models\GeneratedVideo::REVIEW_PENDING ? ' — '.__('cannot be attached yet') : '' }}
                                        </x-filament::badge>
                                        @if ($generation->review_note)
                                            <p>{{ __('Reviewer’s note: :note', ['note' => $generation->review_note]) }}</p>
                                        @endif
                                    </div>
                                @endif

                                <div class="zz-video-gen-card-foot">
                                    <p>
                                        @if ($generation->linkedLabel())
                                            {{ __('Attached to') }} <b>{{ $generation->linkedLabel() }}</b>
                                        @else
                                            {{ __('Not attached to a record yet.') }}
                                        @endif
                                    </p>

                                    <div class="zz-video-gen-foot-actions">
                                        @include('filament.pages.partials.video-drive-status', ['video' => $generation])
                                        <x-filament::button
                                            size="xs"
                                            :color="$generation->is_favorite ? 'warning' : 'gray'"
                                            :icon="$generation->is_favorite ? 'heroicon-s-star' : 'heroicon-o-star'"
                                            wire:click="mountAction('toggleFavorite', { generation: {{ $generation->id }} })"
                                        >
                                            {{ $generation->is_favorite ? __('Favourited') : __('Favourite') }}
                                        </x-filament::button>
                                    </div>
                                </div>
                            @endif
                        </x-filament::section>
                    </div>
                @empty
                    <x-filament::section>
                        {{-- info-tip:keep (empty state) --}}
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            {{ __('No generations yet. Pick a starting image, describe the motion, and press Generate.') }}
                        </p>
                    </x-filament::section>
                @endforelse
            </div>
        </div>
    @endif
</x-filament-panels::page>
