@php
    use App\Filament\Resources\Products\ProductResource;
    use App\Models\Product;
    use App\Support\MoneyFormatter;
    $product = $record;
    $low = $product->isLowStock();
    $status = $product->status ? (Product::STATUSES[$product->status] ?? ucfirst((string) $product->status)) : __('Available');
@endphp

<a href="{{ ProductResource::getUrl('view', ['record' => $product]) }}" wire:navigate class="zz-product-card-link">
<div class="zz-product-card">
    <div class="zz-product-card-top">
        <div class="zz-product-card-identity">
            <b>{{ $product->name }}</b>
            <span>{{ $product->sku ?: '—' }}@if ($product->category) · {{ $product->category->name }}@endif</span>
        </div>
        <span @class(['zz-product-card-status', 'is-inactive' => ! $product->is_active])>
            {{ $product->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-product-card-meta">
        <span @class(['zz-product-card-chip', 'is-warn' => $low])>{{ __('Stock') }}: {{ $product->stock }}</span>
        <span class="zz-product-card-chip">{{ __('Reorder') }}: {{ $product->reorder_level }}</span>
        <span class="zz-product-card-chip">{{ $status }}</span>
    </div>

    <div class="zz-product-card-money">
        <b>{{ MoneyFormatter::screenCurrency($product->selling_price, 'BDT') }}</b>
        @if ($low)
            <span class="is-low">{{ __('Low stock') }}</span>
        @else
            <span>{{ __('Sale price') }}</span>
        @endif
    </div>
</div>
</a>
