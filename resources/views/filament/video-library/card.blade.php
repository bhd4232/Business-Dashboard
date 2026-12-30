@php
    use App\Filament\Pages\VideoGeneration;
    use App\Models\GeneratedVideo;
    use Illuminate\Support\Str;

    $video = $getRecord();
    $livewire = $getLivewire();
    $key = $video->getKey();
    $output = $video->outputUrl();
    $thumb = $video->thumbnailUrl();
    $status = $video->status;
    $statusLabel = match ($status) {
        GeneratedVideo::STATUS_COMPLETED => __('Completed'),
        GeneratedVideo::STATUS_FAILED => __('Failed'),
        default => __('Processing'),
    };
    $statusTone = match ($status) {
        GeneratedVideo::STATUS_COMPLETED => 'ok',
        GeneratedVideo::STATUS_FAILED => 'bad',
        default => 'warn',
    };
    $reviewPending = $video->review_status === GeneratedVideo::REVIEW_PENDING;
    $reviewLabel = in_array($video->review_status, [GeneratedVideo::REVIEW_PENDING, GeneratedVideo::REVIEW_REJECTED, GeneratedVideo::REVIEW_APPROVED], true)
        ? __($video->reviewStatusLabel())
        : null;
    $driveSaved = $video->isSavedToDrive();
    $driveSaving = $video->isSavingToDrive();
    $canSaveDrive = $livewire->driveAvailable() && $video->hasPlayableVideo() && ! $driveSaved && ! $driveSaving;
    $canReview = $livewire->canReview() && $reviewPending;
@endphp

<article class="zz-video-library-card">
    <div class="zz-video-library-poster">
        @if ($thumb)
            <img src="{{ $thumb }}" alt="" loading="lazy" />
        @else
            <span class="zz-video-library-poster-empty"><x-filament::icon icon="heroicon-o-film" /></span>
        @endif

        <span class="zz-video-library-status zz-video-library-status-{{ $statusTone }}">{{ $statusLabel }}</span>

        <button
            type="button"
            class="zz-video-library-star"
            title="{{ $video->is_favorite ? __('Remove favourite') : __('Add to favourites') }}"
            aria-label="{{ $video->is_favorite ? __('Remove favourite') : __('Add to favourites') }}"
            wire:click="mountTableAction('toggleFavorite', '{{ $key }}')"
        >
            <x-filament::icon :icon="$video->is_favorite ? 'heroicon-s-star' : 'heroicon-o-star'" />
        </button>

        @if ($video->hasPlayableVideo())
            <button
                type="button"
                class="zz-video-library-play"
                title="{{ __('Play') }}"
                aria-label="{{ __('Play') }}"
                wire:click="mountTableAction('play', '{{ $key }}')"
            >
                <x-filament::icon icon="heroicon-s-play" />
            </button>
        @endif

        <span class="zz-video-library-duration">{{ __($video->durationLabel()) }}</span>
    </div>

    <div class="zz-video-library-body">
        <p class="zz-video-library-prompt">{{ Str::limit($video->prompt, 160) ?: '—' }}</p>
        <p class="zz-video-library-meta">
            {{ __($video->contextLabel()) }} · {{ __($video->durationLabel()) }} · {{ \App\Support\BanglaDigits::localize((string) $video->created_at?->diffForHumans()) }}
        </p>

        @if ($reviewLabel || $driveSaved)
            <div class="zz-video-library-badges">
                @if ($reviewLabel)
                    <span class="zz-video-library-review {{ $reviewPending ? 'is-pending' : '' }}">{{ $reviewLabel }}</span>
                @endif
                @if ($driveSaved)
                    <span class="zz-video-library-drive">{{ __('Drive saved') }}</span>
                @endif
            </div>
        @endif

        @if ($video->linkedLabel())
            <p class="zz-video-library-linked">{{ __('Attached to') }} <b>{{ $video->linkedLabel() }}</b></p>
        @endif

        <div class="zz-video-library-foot">
            <a href="{{ VideoGeneration::getUrl(['from' => $key]) }}" class="zz-video-library-reuse">
                <x-filament::icon icon="heroicon-o-arrow-path" />
                {{ __('Reuse') }}
            </a>

            <details class="zz-video-library-menu">
                <summary class="zz-video-library-dots" aria-label="{{ __('More actions') }}">⋯</summary>
                <div class="zz-video-library-menu-panel">
                    @if ($output)
                        <a href="{{ $output }}" download class="zz-video-library-menu-item">
                            <x-filament::icon icon="heroicon-o-arrow-down-tray" />
                            {{ __('Download') }}
                        </a>
                    @endif

                    @if ($driveSaved)
                        <a href="{{ $video->drive_url }}" target="_blank" rel="noopener" class="zz-video-library-menu-item">
                            <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" />
                            {{ __('Open in Google Drive') }}
                        </a>
                    @elseif ($canSaveDrive)
                        <button type="button" class="zz-video-library-menu-item" wire:click="mountTableAction('saveToDrive', '{{ $key }}')">
                            <x-filament::icon icon="heroicon-o-cloud-arrow-up" />
                            {{ $video->drive_status === GeneratedVideo::DRIVE_FAILED ? __('Retry Google Drive') : __('Save to Google Drive') }}
                        </button>
                    @endif

                    @if ($canReview)
                        @if ($livewire->canApprove($video))
                            <button type="button" class="zz-video-library-menu-item is-approve" wire:click="mountTableAction('approveReview', '{{ $key }}')">
                                <x-filament::icon icon="heroicon-o-check-circle" />
                                {{ __('Approve') }}
                            </button>
                        @endif
                        <button type="button" class="zz-video-library-menu-item is-reject" wire:click="mountTableAction('rejectReview', '{{ $key }}')">
                            <x-filament::icon icon="heroicon-o-x-circle" />
                            {{ __('Reject') }}
                        </button>
                    @endif
                </div>
            </details>
        </div>
    </div>
</article>
