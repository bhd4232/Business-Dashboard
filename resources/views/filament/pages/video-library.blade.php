<x-filament-panels::page>
    @if (! $this->hasSelectedCompany())
        <x-filament::section>
            {{-- info-tip:keep (prompt: the only content of this section) --}}
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Select a single company from the switcher above to browse its video library.') }}
            </p>
        </x-filament::section>
    @else
        @php($counts = $this->libraryStatusCounts())

        <div class="zz-video-library">
            <div class="zz-video-library-toolbar">
                <label class="zz-video-library-search">
                    <x-filament::icon icon="heroicon-o-magnifying-glass" />
                    <input
                        type="search"
                        wire:model.live.debounce.350ms="librarySearch"
                        placeholder="{{ __('Search prompts or context…') }}"
                        aria-label="{{ __('Search prompts or context…') }}"
                    />
                </label>

                <div class="zz-video-library-chips" aria-label="{{ __('Status') }}">
                    <button
                        type="button"
                        @class(['zz-video-library-chip', 'is-active' => $libraryStatus === null])
                        wire:click="setLibraryStatus(null)"
                    >
                        {{ __('All') }} <small>{{ \App\Support\BanglaDigits::localize((string) $counts['all']) }}</small>
                    </button>
                    <button
                        type="button"
                        @class(['zz-video-library-chip', 'is-active' => $libraryStatus === 'completed'])
                        wire:click="setLibraryStatus('completed')"
                    >
                        {{ __('Completed') }} <small>{{ \App\Support\BanglaDigits::localize((string) $counts['completed']) }}</small>
                    </button>
                    <button
                        type="button"
                        @class(['zz-video-library-chip', 'is-active' => in_array($libraryStatus, ['processing', 'queued'], true)])
                        wire:click="setLibraryStatus('processing')"
                    >
                        {{ __('Processing') }} <small>{{ \App\Support\BanglaDigits::localize((string) $counts['processing']) }}</small>
                    </button>
                    <button
                        type="button"
                        @class(['zz-video-library-chip', 'is-active' => $libraryStatus === 'failed'])
                        wire:click="setLibraryStatus('failed')"
                    >
                        {{ __('Failed') }} <small>{{ \App\Support\BanglaDigits::localize((string) $counts['failed']) }}</small>
                    </button>
                </div>

                <label class="zz-video-library-select">
                    <span>{{ __('Context') }}</span>
                    <select wire:model.live="libraryContext">
                        <option value="">{{ __('All contexts') }}</option>
                        @foreach (\App\Models\GeneratedVideo::CONTEXTS as $key => $label)
                            <option value="{{ $key }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </label>

                <details class="zz-video-library-filters">
                    <summary>
                        {{ __('Filters') }}
                        @if ($libraryFavorites || $libraryReview || $libraryDrive || $libraryAttached || $libraryUser)
                            <span class="zz-video-library-filter-dot" aria-hidden="true"></span>
                        @endif
                    </summary>

                    <div class="zz-video-library-filter-panel">
                        <label class="zz-video-library-check">
                            <input type="checkbox" wire:model.live="libraryFavorites" />
                            {{ __('Favourites') }}
                        </label>

                        <label class="zz-video-library-filter-field">
                            <span>{{ __('Review') }}</span>
                            <select wire:model.live="libraryReview">
                                <option value="">{{ __('Any review state') }}</option>
                                @foreach (\App\Models\GeneratedVideo::REVIEW_STATUSES as $key => $label)
                                    <option value="{{ $key }}">{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="zz-video-library-filter-field">
                            <span>{{ __('Google Drive') }}</span>
                            <select wire:model.live="libraryDrive">
                                <option value="">{{ __('Any Drive state') }}</option>
                                <option value="saved">{{ __('Saved') }}</option>
                                <option value="not_saved">{{ __('Not saved') }}</option>
                            </select>
                        </label>

                        <label class="zz-video-library-filter-field">
                            <span>{{ __('Attached to a record') }}</span>
                            <select wire:model.live="libraryAttached">
                                <option value="">{{ __('Any attachment') }}</option>
                                <option value="yes">{{ __('Attached') }}</option>
                                <option value="no">{{ __('Not attached') }}</option>
                            </select>
                        </label>

                        <label class="zz-video-library-filter-field">
                            <span>{{ __('Created by') }}</span>
                            <select wire:model.live="libraryUser">
                                <option value="">{{ __('Anyone') }}</option>
                                @foreach ($this->creatorOptions() as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>

                        <button type="button" class="zz-video-library-clear" wire:click="clearLibraryFilters">
                            {{ __('Clear filters') }}
                        </button>
                    </div>
                </details>
            </div>

            <div class="zz-video-library-heading">
                <h2>{{ $libraryStatus === null ? __('All videos') : __(\Illuminate\Support\Str::headline($libraryStatus)) }}</h2>
                <span>{{ \App\Support\BanglaDigits::localize((string) $counts['all']) }} {{ __('videos') }}</span>
            </div>

            {{ $this->table }}
        </div>
    @endif
</x-filament-panels::page>
