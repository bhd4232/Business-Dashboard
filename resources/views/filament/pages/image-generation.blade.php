<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to use Image Generation.') }}
            </p>
        </x-filament::section>
    @else
        @php($generations = $this->recentGenerations())

        <div class="zz-image-gen-workspace">
            <div class="zz-image-gen-composer-col">
                <div class="zz-image-gen-form-card">
                    <x-filament::section
                        icon="heroicon-o-sparkles"
                        :heading="\App\Support\InfoTip::heading(__('New image'), __('Describe what you want — or upload a photo to reimagine or cut out. Generation runs in the background; results appear below.'))"
                    >
                        <form wire:submit="generate" id="image-generation-form">
                            {{ $this->form }}
                        </form>

                        <div class="zz-image-gen-form-actions">
                            @if ($this->promptEnhancerAvailable())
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

                            <span class="zz-image-gen-hint">{{ __('Background generation') }}</span>

                            <x-filament::button
                                wire:click="generate"
                                wire:loading.attr="disabled"
                                wire:target="generate"
                                icon="heroicon-o-sparkles"
                                :disabled="! $this->hasConfiguredProvider()"
                                class="zz-image-gen-generate"
                            >
                                {{ __('Generate') }}
                            </x-filament::button>
                        </div>
                    </x-filament::section>
                </div>

                @if (! $this->hasConfiguredProvider())
                    <div class="zz-image-gen-warning">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                        <span>{{ __('No image provider is configured yet. A super admin can add one on Settings → Integrations → Image Providers.') }}</span>
                    </div>
                @endif

                @php($remaining = $this->remainingMonthlyAllowance())
                @if (! is_null($remaining))
                    <div class="zz-image-gen-allowance">
                        <span>{{ __('Monthly allowance') }}</span>
                        <b>{{ $remaining }}</b>
                        <span>{{ $remaining === 1 ? __('image left this month') : __('images left this month') }}</span>
                    </div>
                @endif
            </div>

            <div class="zz-image-gen-history-col">
                <div class="zz-image-gen-history-heading">
                    <h3>{{ __('Recent generations') }}</h3>
                    <span>{{ \App\Support\BanglaDigits::localize((string) $generations->count()) }} {{ __('results') }}</span>
                </div>

                @forelse ($generations as $generation)
                    <div class="zz-image-gen-history-card">
                        <x-filament::section>
                            <div class="zz-image-gen-card-head">
                                <div class="zz-image-gen-card-title">
                                    <p class="zz-image-gen-prompt">
                                        @if ($generation->isDerived())
                                            <span class="zz-image-gen-derived">{{ __($generation->operationLabel()) }}</span>
                                        @endif
                                        {{ \Illuminate\Support\Str::limit($generation->prompt, 160) ?: '—' }}
                                    </p>
                                    <p class="zz-image-gen-meta">
                                        {{ __($generation->contextLabel()) }}
                                        &middot; {{ \App\Support\BanglaDigits::localize((string) $generation->aspect_ratio) }}
                                        &middot; {{ $generation->provider_label ?: $generation->api_format }}
                                        &middot; {{ \App\Support\BanglaDigits::localize((string) $generation->created_at?->diffForHumans()) }}
                                    </p>
                                </div>

                                @php($status = $generation->status)
                                <x-filament::badge :color="match ($status) {
                                    \App\Models\GeneratedImage::STATUS_COMPLETED => 'success',
                                    \App\Models\GeneratedImage::STATUS_FAILED => 'danger',
                                    default => 'warning',
                                }">
                                    {{ __(\Illuminate\Support\Str::headline($status)) }}
                                </x-filament::badge>
                            </div>

                            @if ($status === \App\Models\GeneratedImage::STATUS_FAILED)
                                <p class="zz-image-gen-error">
                                    {{ $generation->error_message ?: __('The image could not be generated.') }}
                                </p>
                            @elseif ($status !== \App\Models\GeneratedImage::STATUS_COMPLETED)
                                <p class="zz-image-gen-pending">
                                    <x-filament::loading-indicator class="h-4 w-4" />
                                    {{ __('Generating') }} {{ $generation->variations_requested > 1 ? $generation->variations_requested.' '.__('images') : __('your image') }}…
                                </p>
                            @else
                                <div class="zz-image-gen-outputs">
                                    @foreach ($generation->outputUrls() as $index => $url)
                                        <div class="zz-image-gen-output">
                                            <a href="{{ $url }}" target="_blank" rel="noopener" class="zz-image-gen-thumb" title="{{ __('Open image') }}">
                                                <img src="{{ $url }}" alt="" loading="lazy" />
                                            </a>

                                            <div class="zz-image-gen-output-actions">
                                                <button
                                                    type="button"
                                                    class="zz-image-gen-iconbtn"
                                                    title="{{ __('Product') }}"
                                                    aria-label="{{ __('Product') }}"
                                                    wire:click="mountAction('attachToProduct', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                >
                                                    <x-filament::icon icon="heroicon-o-shopping-bag" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="zz-image-gen-iconbtn"
                                                    title="{{ __('Offer banner') }}"
                                                    aria-label="{{ __('Offer banner') }}"
                                                    wire:click="mountAction('attachToOffer', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                >
                                                    <x-filament::icon icon="heroicon-o-rectangle-group" />
                                                </button>
                                                @if ($this->canRegenerateFromImage())
                                                    <button
                                                        type="button"
                                                        class="zz-image-gen-iconbtn"
                                                        title="{{ __('Regenerate') }}"
                                                        aria-label="{{ __('Regenerate') }}"
                                                        wire:click="mountAction('regenerateFromImage', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                    >
                                                        <x-filament::icon icon="heroicon-o-arrow-path" />
                                                    </button>
                                                @endif
                                                @if ($this->canRemoveBackground())
                                                    <button
                                                        type="button"
                                                        class="zz-image-gen-iconbtn"
                                                        title="{{ __('Remove bg') }}"
                                                        aria-label="{{ __('Remove bg') }}"
                                                        wire:click="mountAction('removeBackground', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                    >
                                                        <x-filament::icon icon="heroicon-o-scissors" />
                                                    </button>
                                                @endif
                                                <a
                                                    href="{{ $url }}"
                                                    download
                                                    class="zz-image-gen-iconbtn"
                                                    title="{{ __('Download') }}"
                                                    aria-label="{{ __('Download') }}"
                                                >
                                                    <x-filament::icon icon="heroicon-o-arrow-down-tray" />
                                                </a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                @if (in_array($generation->review_status, [\App\Models\GeneratedImage::REVIEW_PENDING, \App\Models\GeneratedImage::REVIEW_REJECTED], true))
                                    <div class="zz-image-gen-review">
                                        <x-filament::badge :color="$generation->review_status === \App\Models\GeneratedImage::REVIEW_PENDING ? 'warning' : 'danger'" icon="heroicon-o-shield-check">
                                            {{ __($generation->reviewStatusLabel()) }}{{ $generation->review_status === \App\Models\GeneratedImage::REVIEW_PENDING ? ' — '.__('cannot be attached yet') : '' }}
                                        </x-filament::badge>
                                    </div>
                                @endif

                                <div class="zz-image-gen-card-foot">
                                    <p>
                                        @if ($generation->linkedLabel())
                                            {{ __('Attached to') }} <b>{{ $generation->linkedLabel() }}</b>
                                        @else
                                            {{ __('Not attached to a record yet.') }}
                                        @endif
                                    </p>

                                    <div class="zz-image-gen-foot-actions">
                                        <x-filament::button
                                            size="xs"
                                            :color="$generation->is_favorite ? 'warning' : 'gray'"
                                            :icon="$generation->is_favorite ? 'heroicon-s-star' : 'heroicon-o-star'"
                                            wire:click="mountAction('toggleFavorite', { generation: {{ $generation->id }} })"
                                        >
                                            {{ $generation->is_favorite ? __('Favourited') : __('Favourite') }}
                                        </x-filament::button>

                                        @if ($generation->is_video_reference)
                                            <x-filament::badge color="info" icon="heroicon-o-film">{{ __('Video reference') }}</x-filament::badge>
                                        @elseif ($generation->isAttachable())
                                            <x-filament::button
                                                size="xs"
                                                color="gray"
                                                icon="heroicon-o-film"
                                                wire:click="mountAction('useAsVideoReference', { generation: {{ $generation->id }} })"
                                            >
                                                {{ __('Mark as video reference') }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </x-filament::section>
                    </div>
                @empty
                    <x-filament::section>
                        {{-- info-tip:keep (empty state) --}}
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            {{ __('No generations yet. Fill in a prompt above and press Generate.') }}
                        </p>
                    </x-filament::section>
                @endforelse
            </div>
        </div>
    @endif
</x-filament-panels::page>
