@php
    use App\Filament\Resources\Products\ProductResource;
    use App\Models\Product;
    use App\Support\CompanyMedia;
    use App\Support\MoneyFormatter;
    use Illuminate\Support\Str;
    $product = $record;
    $low = $product->isLowStock();
    $status = $product->status ? __(Product::STATUSES[$product->status] ?? ucfirst((string) $product->status)) : __('Available');
    $imageUrl = CompanyMedia::filamentPublicUrl($product->image, $product);
    $initials = Str::upper(
        collect(explode(' ', trim((string) $product->name)))
            ->filter(fn (string $part): bool => preg_match('/[\p{L}\p{N}]/u', $part) === 1)
            ->map(fn (string $part): string => Str::substr(preg_replace('/[^\p{L}\p{N}]+/u', '', $part) ?: $part, 0, 1))
            ->take(2)
            ->implode(''),
    );
@endphp

<a href="{{ ProductResource::getUrl('view', ['record' => $product]) }}" wire:navigate class="zz-product-card-link">
<div class="zz-product-card">
    <div class="zz-product-card-top">
        <div @class(['zz-product-card-media', 'is-empty' => ! $imageUrl])>
            @if ($imageUrl)
                <img
                    src="{{ $imageUrl }}"
                    alt="{{ $product->name }}"
                    loading="lazy"
                    decoding="async"
                    onerror="this.style.display='none'; this.parentElement.classList.add('is-empty');"
                >
            @endif
            <span class="zz-product-card-media-initial" aria-hidden="true">{{ $initials ?: '—' }}</span>
        </div>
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
