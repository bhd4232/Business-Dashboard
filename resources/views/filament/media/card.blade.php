@php
    use App\Services\CompanyContext;
    use App\Support\CompanyMedia;

    $media = $record;
    $imageUrl = CompanyMedia::filamentPublicUrl($media->path, $media);
    $isAllCompanies = app(CompanyContext::class)->isAllCompanies();
@endphp

<div class="zz-media-card">
    <div class="zz-media-card-image {{ $imageUrl ? '' : 'is-empty' }}">
        @if ($imageUrl)
            <img
                src="{{ $imageUrl }}"
                alt="{{ $media->original_filename ?: __('Image') }}"
                loading="lazy"
                decoding="async"
            >
        @else
            <x-filament::icon icon="heroicon-o-photo" class="h-6 w-6" />
        @endif
    </div>

    <div class="zz-media-card-body">
        <b>{{ $media->original_filename ?: __('Image') }}</b>
        <div class="zz-media-card-meta">
            @if ($media->size !== null)
                <span>{{ \App\Support\BanglaDigits::numberFormat($media->size / 1024, 1) }} KB</span>
            @endif
            @if ($media->created_at)
                <span>{{ \App\Support\BanglaDigits::localize($media->created_at->diffForHumans()) }}</span>
            @endif
        </div>
        @if ($isAllCompanies && $media->company)
            <span class="zz-media-card-company">{{ $media->company->name }}</span>
        @endif
    </div>
</div>
