@php
    use App\Support\BanglaDigits;
    use App\Support\CompanyMedia;
    use App\Support\LocalTime;
    use App\Support\StorefrontCategoryIcons;
    use Illuminate\Support\Str;

    $category = $getLivewire()->getRecord();
    $imageUrl = CompanyMedia::filamentPublicUrl($category->image, $category);
    $icon = StorefrontCategoryIcons::normalize($category->icon);
    $category->loadCount('products');
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-category-media">
        @if ($imageUrl)
            <img src="{{ $imageUrl }}" alt="{{ $category->name }}">
        @elseif ($icon)
            <x-filament::icon :icon="$icon" class="h-8 w-8" />
        @else
            <span class="zz-category-initial">{{ Str::upper(Str::substr($category->name, 0, 1)) }}</span>
        @endif
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Product category') }}</p>
        <h2>{{ $category->name }}</h2>
        <p class="zz-pd-sub">{{ __('Slug') }}: {{ $category->slug }}</p>
        @if ($category->tagline)
            <p class="zz-pd-sub">{{ $category->tagline }}</p>
        @endif
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $category->is_active ? 'ok' : 'bad' }}">{{ $category->is_active ? __('Active') : __('Inactive') }}</span>
            <span class="zz-pd-chip">{{ __('Products') }} {{ BanglaDigits::numberFormat($category->products_count) }}</span>
            <span class="zz-pd-chip">{{ __('Created') }} {{ LocalTime::date($category->created_at, '—') }}</span>
        </div>
    </div>
</div>
