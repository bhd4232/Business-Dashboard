@php
    use App\Support\CompanyMedia;
    use Illuminate\Support\Str;

    $page = $record;
    $imageUrl = CompanyMedia::publicUrl($page->cover_image, $page);
    $site = $page->storefrontSetting?->siteTypeLabel() ?? __('All sites');
    $excerpt = filled($page->excerpt) ? Str::limit((string) $page->excerpt, 160) : null;
@endphp

<div class="zz-page-card">
    <div class="zz-page-card-top">
        <div class="zz-page-card-media {{ $imageUrl ? '' : 'is-empty' }}">
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $page->title }}" loading="lazy" decoding="async">
            @else
                <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
            @endif
        </div>

        <div class="zz-page-card-identity">
            <b>{{ $page->title }}</b>
            <span>{{ __('Slug') }}: {{ $page->slug }}</span>
            @if ($excerpt)
                <span>{{ $excerpt }}</span>
            @endif
        </div>

        <span @class(['zz-page-card-status', 'is-draft' => ! $page->is_published])>
            {{ $page->is_published ? __('Published') : __('Draft') }}
        </span>
    </div>

    <div class="zz-page-card-chips">
        <span class="zz-page-card-chip">{{ $site }}</span>
        <span class="zz-page-card-chip">{{ __('Sort order') }}: {{ \App\Support\BanglaDigits::numberFormat($page->sort_order) }}</span>
    </div>

    <div class="zz-page-card-meta">
        @if ($page->updated_at)
            <span>{{ __('Updated') }} {{ \App\Support\BanglaDigits::localize($page->updated_at->diffForHumans()) }}</span>
        @endif
        @if ($page->trashed())
            <span>{{ __('Moved to trash at') }} {{ $page->deleted_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
        @endif
    </div>
</div>
