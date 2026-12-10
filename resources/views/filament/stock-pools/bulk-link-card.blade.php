@php
    use App\Filament\Resources\StockPools\StockPoolResource;
    use App\Models\Product;

    $product = $record;
    $pool = $product->stockPool;
    $isSource = $pool && (int) $pool->source_product_id === (int) $product->getKey();

    if (! $pool) {
        $poolLabel = __('Not pooled');
    } else {
        $others = StockPoolResource::memberProducts($pool)
            ->reject(fn (Product $member): bool => (int) $member->getKey() === (int) $product->getKey())
            ->map(fn (Product $member): ?string => $member->company?->name)
            ->filter()
            ->unique()
            ->sort()
            ->implode(', ');
        $poolLabel = $others !== ''
            ? ($isSource ? __('Source') : __('Member')).' · '.$others
            : ($isSource ? __('Source') : __('Member'));
    }
@endphp

<div class="zz-bulk-pool-card">
    <div class="zz-bulk-pool-card-top">
        <div class="zz-bulk-pool-card-media">
            <x-filament::icon icon="heroicon-o-squares-2x2" class="h-5 w-5" />
        </div>
        <div class="zz-bulk-pool-card-identity">
            <b>{{ $product->name }}</b>
            <span>{{ __('SKU') }}: {{ $product->sku ?: '—' }}</span>
        </div>
        <span class="zz-bulk-pool-card-stock">{{ __('Stock') }} {{ $product->stock }}</span>
    </div>
    <div class="zz-bulk-pool-card-meta">
        <span>{{ __('Current pool') }}: {{ $poolLabel }}</span>
    </div>
</div>
