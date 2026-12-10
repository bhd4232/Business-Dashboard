@php
    use App\Models\Product;

    $product = $record;
    $warehouse = $column->getLivewire()->selectedWarehouse();
    $warehouseStock = $column->getLivewire()->warehouseStock($product);
    $low = $warehouseStock <= (int) $product->reorder_level;
    $status = $product->status === Product::STATUS_COMING_SOON ? __('Coming soon') : __('Available');
    $details = trim(
        ($product->sku ? __('SKU').': '.$product->sku : '').
        ($product->category ? ' · '.$product->category->name : ''),
        ' ·',
    );
@endphp

<div class="zz-stock-report-card">
    <div class="zz-stock-report-card-top">
        <div class="zz-stock-report-card-identity">
            <b>{{ $product->name }}</b>
            @if ($details)
                <span>{{ $details }}</span>
            @endif
        </div>
        <span class="zz-stock-report-card-status {{ $product->status === Product::STATUS_COMING_SOON ? 'is-warn' : 'is-ok' }}">{{ $status }}</span>
    </div>

    <div class="zz-stock-report-card-metrics">
        <div>
            <span>{{ __('Stock in :warehouse', ['warehouse' => $warehouse?->name ?: __('Warehouse')]) }}</span>
            <b class="{{ $low ? 'is-low' : 'is-ok' }}">{{ $warehouseStock }}</b>
        </div>
        <div>
            <span>{{ __('Total stock') }}</span>
            <b>{{ (int) $product->stock }}</b>
        </div>
    </div>

    <div class="zz-stock-report-card-meta">
        <span>{{ __('Reorder') }} {{ $product->reorder_level }}</span>
        @if ($low)
            <span class="zz-stock-report-card-low">{{ __('Low stock') }}</span>
        @endif
    </div>
</div>
