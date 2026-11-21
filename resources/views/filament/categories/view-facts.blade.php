@php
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
        <b>{{ $productCount }}</b>
        <small>{{ __('Linked products') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Icon fallback') }}</span>
        <b>{{ $iconLabel }}</b>
        <small>{{ __('Category icon') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Updated') }}</span>
        <b>{{ $category->updated_at?->format('d M Y') ?: '—' }}</b>
        <small>{{ $category->updated_at?->format('H:i') ?: '—' }}</small>
    </div>
</div>
