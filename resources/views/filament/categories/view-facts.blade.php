@php
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;
    use App\Support\StorefrontCategoryIcons;

    $category = $getLivewire()->getRecord();
    $iconLabel = StorefrontCategoryIcons::label($category->icon) ?: __('Category initial');
    $productCount = $category->products_count ?? $category->products()->count();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Status') }}</span>
        <b>{{ $category->is_active ? __('Active') : __('Inactive') }}</b>
        <small>{{ __('Storefront') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Products') }}</span>
        <b>{{ BanglaDigits::numberFormat($productCount) }}</b>
        <small>{{ __('Linked products') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Icon fallback') }}</span>
        <b>{{ $iconLabel }}</b>
        <small>{{ __('Category icon') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Updated') }}</span>
        <b>{{ LocalTime::date($category->updated_at, '—') }}</b>
        <small>{{ LocalTime::time($category->updated_at, '—') }}</small>
    </div>
</div>
