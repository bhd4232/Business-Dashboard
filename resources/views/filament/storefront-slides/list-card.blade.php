@php
    use App\Support\CompanyMedia;
    use App\Support\StorefrontThemeRegistry;
    use Illuminate\Support\Str;

    $slide = $record;
    $imageUrl = CompanyMedia::publicUrl($slide->image, $slide);
    $site = $slide->storefrontSetting?->siteTypeLabel() ?? __('All sites');
    $theme = $slide->theme === null
        ? __('Any theme')
        : (StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::normalizeTheme($slide->theme)] ?? $slide->theme);
    $destination = $slide->cta_url
        ?: ($slide->product?->name ? __('Product').': '.$slide->product->name : __('Image only'));
@endphp

<div class="zz-slide-card">
    <div class="zz-slide-card-top">
        <div class="zz-slide-card-media {{ $imageUrl ? '' : 'is-empty' }}">
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $slide->heading ?: __('Hero slide') }}" loading="lazy" decoding="async">
            @else
                <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5" />
            @endif
        </div>

        <div class="zz-slide-card-identity">
            <b>{{ $slide->heading ?: __('Image only') }}</b>
            @if ($slide->eyebrow)
                <span>{{ $slide->eyebrow }}</span>
            @endif
            @if ($slide->subheading)
                <span>{{ $slide->subheading }}</span>
            @endif
        </div>

        <span @class(['zz-slide-card-status', 'is-inactive' => ! $slide->is_active])>
            {{ $slide->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-slide-card-chips">
        <span class="zz-slide-card-chip">{{ $site }}</span>
        <span class="zz-slide-card-chip">{{ $theme }}</span>
        <span class="zz-slide-card-chip">{{ __('Sort order') }}: {{ \App\Support\BanglaDigits::numberFormat($slide->sort_order) }}</span>
    </div>

    <div class="zz-slide-card-destination">
        <span>{{ __('Opens') }}:</span> {{ Str::limit((string) $destination, 90) }}
    </div>

    @if ($slide->starts_at || $slide->ends_at)
        <div class="zz-slide-card-meta">
            @if ($slide->starts_at)
                <span>{{ __('Starts at') }} {{ $slide->starts_at->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
            @endif
            @if ($slide->ends_at)
                <span>{{ __('Ends at') }} {{ $slide->ends_at->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
            @endif
        </div>
    @endif

    @if ($slide->trashed())
        <div class="zz-slide-card-meta">{{ __('Moved to trash at') }} {{ $slide->deleted_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</div>
    @endif
</div>
