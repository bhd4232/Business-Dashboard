@php
    use App\Filament\Resources\StockPools\StockPoolResource;
    use App\Models\Product;

    $pool = $record;
    $members = StockPoolResource::memberProducts($pool)
        ->reject(fn (Product $product): bool => (int) $product->getKey() === (int) $pool->source_product_id);
    $companies = $members
        ->map(fn (Product $product): ?string => $product->company?->name)
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp

<div class="zz-pool-card">
    <div class="zz-pool-card-top">
        <div class="zz-pool-card-media">
            <x-filament::icon icon="heroicon-o-squares-2x2" class="h-5 w-5" />
        </div>
        <div class="zz-pool-card-identity">
            <b>{{ $pool->sourceProduct?->name ?: '—' }}</b>
            <span>{{ __('Source product') }}@if ($pool->sourceProduct?->sku) · {{ $pool->sourceProduct->sku }}@endif</span>
            <span>{{ $pool->sourceProduct?->company?->name ?: '—' }}</span>
        </div>
    </div>

    <div class="zz-pool-card-links">
        <span>{{ __('Pools into') }}</span>
        <div class="zz-pool-card-chips">
            @forelse ($companies as $company)
                <span class="zz-pool-card-chip">{{ $company }}</span>
            @empty
                <span class="zz-pool-card-chip">—</span>
            @endforelse
        </div>
    </div>

    <div class="zz-pool-card-bottom">
        <span>{{ __('Linked products') }} <b>{{ $members->count() }}</b></span>
        <span>{{ __('Live shared stock') }} <strong>{{ (int) $pool->sourceProduct?->stock }}</strong></span>
    </div>

    @if ($pool->trashed())
        <div class="zz-pool-card-trash">{{ __('Moved to trash at') }} {{ $pool->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
