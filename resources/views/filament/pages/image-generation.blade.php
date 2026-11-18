<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to use Image Generation.') }}
            </p>
        </x-filament::section>
    @else
        <div class="zz-image-gen-form">
            <x-filament::section
                icon="heroicon-o-sparkles"
                :heading="\App\Support\InfoTip::heading(__('New image'), __('Describe what you want — or upload a photo to reimagine or cut out. Generation runs in the background; results appear below.'))"
            >
                <form wire:submit="generate" id="image-generation-form" class="space-y-6">
                    {{ $this->form }}
                </form>
            </x-filament::section>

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

        <div
            class="zz-image-gen-history"
            @if ($this->hasPendingGenerations()) wire:poll.5s @endif
        >
            <div class="zz-image-gen-history-heading">
                <h3>{{ __('Your recent generations') }}</h3>
            </div>

            @forelse ($this->recentGenerations() as $generation)
                <div class="zz-image-gen-history-card">
                    <x-filament::section>
                        <div class="flex flex-col gap-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0 space-y-1">
                                    <p class="text-sm text-gray-950 dark:text-white">
                                        @if ($generation->isDerived())
                                            <span class="mr-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ __($generation->operationLabel()) }}</span>
                                        @endif
                                        {{ \Illuminate\Support\Str::limit($generation->prompt, 160) ?: '—' }}
                                    </p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ __($generation->contextLabel()) }}
                                        &middot; {{ $generation->aspect_ratio }}
                                        &middot; {{ $generation->provider_label ?: $generation->api_format }}
                                        &middot; {{ $generation->created_at?->diffForHumans() }}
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
                                <p class="text-sm text-danger-600 dark:text-danger-400">
                                    {{ $generation->error_message ?: __('The image could not be generated.') }}
                                </p>
                            @elseif ($status !== \App\Models\GeneratedImage::STATUS_COMPLETED)
                                <p class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                                    <x-filament::loading-indicator class="h-4 w-4" />
                                    {{ __('Generating') }} {{ $generation->variations_requested > 1 ? $generation->variations_requested.' '.__('images') : __('your image') }}…
                                </p>
                            @else
                                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                    @foreach ($generation->outputUrls() as $index => $url)
                                        <div class="flex flex-col gap-1.5">
                                            <div class="group relative overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">
                                                <a href="{{ $url }}" target="_blank" rel="noopener">
                                                    <img src="{{ $url }}" alt="" class="aspect-square w-full object-cover" loading="lazy" />
                                                </a>
                                                <a
                                                    href="{{ $url }}"
                                                    download
                                                    class="absolute bottom-1 right-1 rounded-md bg-gray-950/70 px-2 py-1 text-xs font-medium text-white opacity-0 transition group-hover:opacity-100"
                                                >
                                                    {{ __('Download') }}
                                                </a>
                                            </div>
                                            <div class="flex flex-wrap gap-1">
                                                <x-filament::button
                                                    size="xs"
                                                    color="gray"
                                                    icon="heroicon-o-shopping-bag"
                                                    wire:click="mountAction('attachToProduct', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                >
                                                    {{ __('Product') }}
                                                </x-filament::button>
                                                <x-filament::button
                                                    size="xs"
                                                    color="gray"
                                                    icon="heroicon-o-rectangle-group"
                                                    wire:click="mountAction('attachToOffer', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                >
                                                    {{ __('Offer banner') }}
                                                </x-filament::button>
                                                @if ($this->canRegenerateFromImage())
                                                    <x-filament::button
                                                        size="xs"
                                                        color="gray"
                                                        icon="heroicon-o-arrow-path"
                                                        wire:click="mountAction('regenerateFromImage', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                    >
                                                        {{ __('Regenerate') }}
                                                    </x-filament::button>
                                                @endif
                                                @if ($this->canRemoveBackground())
                                                    <x-filament::button
                                                        size="xs"
                                                        color="gray"
                                                        icon="heroicon-o-scissors"
                                                        wire:click="mountAction('removeBackground', { generation: {{ $generation->id }}, image: {{ $index }} })"
                                                    >
                                                        {{ __('Remove bg') }}
                                                    </x-filament::button>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                @if (in_array($generation->review_status, [\App\Models\GeneratedImage::REVIEW_PENDING, \App\Models\GeneratedImage::REVIEW_REJECTED], true))
                                    <x-filament::badge :color="$generation->review_status === \App\Models\GeneratedImage::REVIEW_PENDING ? 'warning' : 'danger'" icon="heroicon-o-shield-check">
                                        {{ __($generation->reviewStatusLabel()) }}{{ $generation->review_status === \App\Models\GeneratedImage::REVIEW_PENDING ? ' — '.__('cannot be attached yet') : '' }}
                                    </x-filament::badge>
                                @endif

                                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3 dark:border-white/5">
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        @if ($generation->linkedLabel())
                                            {{ __('Attached to') }} <span class="font-medium text-gray-700 dark:text-gray-300">{{ $generation->linkedLabel() }}</span>
                                        @else
                                            {{ __('Not attached to a record yet.') }}
                                        @endif
                                    </p>

                                    <div class="flex flex-wrap items-center gap-2">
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
                                        @else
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
                        </div>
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

        <div class="zz-image-gen-footer">
            @if ($this->promptEnhancerAvailable())
                <x-filament::button
                    wire:click="mountAction('enhancePrompt')"
                    wire:loading.attr="disabled"
                    color="gray"
                    icon="heroicon-o-sparkles"
                    class="zz-image-gen-enhance"
                >
                    {{ __('Enhance') }}
                </x-filament::button>
            @endif
            <x-filament::button
                wire:click="generate"
                wire:loading.attr="disabled"
                wire:target="generate"
                icon="heroicon-o-sparkles"
                :disabled="! $this->hasConfiguredProvider()"
                class="zz-image-gen-save"
            >
                {{ __('Generate') }}
            </x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
