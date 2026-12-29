@php
    use App\Filament\Pages\ImageGeneration;
    use App\Models\GeneratedImage;
    use Illuminate\Support\Str;

    $image = $getRecord();
    $livewire = $getLivewire();
    $key = $image->getKey();
    $output = $image->outputUrls()[0] ?? null;
    $status = $image->status;
    $statusLabel = match ($status) {
        GeneratedImage::STATUS_COMPLETED => __('Completed'),
        GeneratedImage::STATUS_FAILED => __('Failed'),
        default => __('Processing'),
    };
    $statusTone = match ($status) {
        GeneratedImage::STATUS_COMPLETED => 'ok',
        GeneratedImage::STATUS_FAILED => 'bad',
        default => 'warn',
    };
    $reviewPending = $image->review_status === GeneratedImage::REVIEW_PENDING;
    $reviewLabel = in_array($image->review_status, [GeneratedImage::REVIEW_PENDING, GeneratedImage::REVIEW_REJECTED, GeneratedImage::REVIEW_APPROVED], true)
        ? __($image->reviewStatusLabel())
        : null;
    $canMarkReference = ! $image->is_video_reference && $status === GeneratedImage::STATUS_COMPLETED && $image->isAttachable();
    $canReview = $livewire->canReview() && $reviewPending;
@endphp

<article class="zz-image-library-card">
    <div class="zz-image-library-poster">
        @if ($output)
            <a href="{{ $output }}" target="_blank" rel="noopener" title="{{ __('Open image') }}">
                <img src="{{ $output }}" alt="" loading="lazy" />
            </a>
        @else
            <span class="zz-image-library-poster-empty"><x-filament::icon icon="heroicon-o-photo" /></span>
        @endif

        <span class="zz-image-library-status zz-image-library-status-{{ $statusTone }}">{{ $statusLabel }}</span>

        <button
            type="button"
            class="zz-image-library-star"
            title="{{ $image->is_favorite ? __('Remove favourite') : __('Add to favourites') }}"
            aria-label="{{ $image->is_favorite ? __('Remove favourite') : __('Add to favourites') }}"
            wire:click="mountTableAction('toggleFavorite', '{{ $key }}')"
        >
            <x-filament::icon :icon="$image->is_favorite ? 'heroicon-s-star' : 'heroicon-o-star'" />
        </button>

        @if ($image->is_video_reference)
            <span class="zz-image-library-ref">{{ __('Video ref') }}</span>
        @endif
    </div>

    <div class="zz-image-library-body">
        <p class="zz-image-library-prompt">{{ Str::limit($image->prompt, 160) ?: '—' }}</p>
        <p class="zz-image-library-meta">
            {{ __($image->contextLabel()) }} · {{ __($image->operationLabel()) }} · {{ \App\Support\BanglaDigits::localize((string) $image->aspect_ratio) }} · {{ \App\Support\BanglaDigits::localize((string) $image->created_at?->diffForHumans()) }}
        </p>

        @if ($reviewLabel)
            <div class="zz-image-library-badges">
                <span class="zz-image-library-review {{ $reviewPending ? 'is-pending' : '' }}">{{ $reviewLabel }}</span>
            </div>
        @endif

        @if ($image->linkedLabel())
            <p class="zz-image-library-linked">{{ __('Attached to') }} <b>{{ $image->linkedLabel() }}</b></p>
        @endif

        <div class="zz-image-library-foot">
            <a href="{{ ImageGeneration::getUrl(['from' => $key]) }}" class="zz-image-library-reuse">
                <x-filament::icon icon="heroicon-o-arrow-path" />
                {{ __('Reuse prompt') }}
            </a>

            @if ($canMarkReference || $canReview)
                <details class="zz-image-library-menu">
                    <summary class="zz-image-library-dots" aria-label="{{ __('More actions') }}">⋯</summary>
                    <div class="zz-image-library-menu-panel">
                        @if ($canMarkReference)
                            <button type="button" class="zz-image-library-menu-item" wire:click="mountTableAction('markVideoReference', '{{ $key }}')">
                                <x-filament::icon icon="heroicon-o-film" />
                                {{ __('Mark as video reference') }}
                            </button>
                        @endif
                        @if ($canReview)
                            @if ($livewire->canApprove($image))
                                <button type="button" class="zz-image-library-menu-item is-approve" wire:click="mountTableAction('approveReview', '{{ $key }}')">
                                    <x-filament::icon icon="heroicon-o-check-circle" />
                                    {{ __('Approve') }}
                                </button>
                            @endif
                            <button type="button" class="zz-image-library-menu-item is-reject" wire:click="mountTableAction('rejectReview', '{{ $key }}')">
                                <x-filament::icon icon="heroicon-o-x-circle" />
                                {{ __('Reject') }}
                            </button>
                        @endif
                    </div>
                </details>
            @endif
        </div>
    </div>
</article>
