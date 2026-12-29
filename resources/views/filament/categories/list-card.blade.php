@php
    use App\Support\BanglaDigits;
    use App\Support\CompanyMedia;
    use App\Support\LocalTime;
    use App\Support\StorefrontCategoryIcons;
    use Illuminate\Support\Str;

    $category = $record;
    $imageUrl = CompanyMedia::filamentPublicUrl($category->image, $category);
    $icon = StorefrontCategoryIcons::normalize($category->icon);
    $iconLabel = StorefrontCategoryIcons::label($category->icon);
    $description = $category->description ? Str::limit($category->description, 110) : null;
@endphp

<div class="zz-category-card">
    <div class="zz-category-card-top">
        <div class="zz-category-card-media">
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $category->name }}">
            @elseif ($icon)
                <x-filament::icon :icon="$icon" class="h-5 w-5" />
            @else
                <span>{{ Str::upper(Str::substr($category->name, 0, 1)) }}</span>
            @endif
        </div>
        <div class="zz-category-card-identity">
            <b>{{ $category->name }}</b>
            <span>{{ __('Slug') }}: {{ $category->slug }}</span>
            @if ($category->tagline)
                <span>{{ $category->tagline }}</span>
            @endif
        </div>
        @unless ($category->is_active)
            <span class="zz-category-card-status">{{ __('Inactive') }}</span>
        @endunless
    </div>

    <div class="zz-category-card-meta">
        <span class="zz-category-card-chip">{{ __('Products') }} {{ BanglaDigits::numberFormat($category->products_count) }}</span>
        @if ($iconLabel)
            <span class="zz-category-card-chip">{{ $iconLabel }}</span>
        @endif
    </div>

    @if ($description)
        <p class="zz-category-card-description">{{ $description }}</p>
    @endif

    @if ($category->trashed())
        <div class="zz-category-card-trash">{{ __('Moved to trash at') }} {{ LocalTime::dateTime($category->deleted_at) }}</div>
    @endif
</div>
