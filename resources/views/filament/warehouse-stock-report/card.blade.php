@php
    use App\Models\Product;
    use App\Support\BanglaDigits;

    $product = $record;
    $warehouse = $column->getLivewire()->selectedWarehouse();
    $warehouseStock = $column->getLivewire()->warehouseStock($product);
    $low = $warehouseStock <= (int) $product->reorder_level;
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
        @if ($product->status === Product::STATUS_COMING_SOON)
            <span class="zz-stock-report-card-status is-warn">{{ __('Coming soon') }}</span>
        @endif
    </div>

    <div class="zz-stock-report-card-metrics">
        <div>
            <span>{{ __('Stock in :warehouse', ['warehouse' => $warehouse?->name ?: __('Warehouse')]) }}</span>
            <b class="{{ $low ? 'is-low' : 'is-ok' }}">{{ BanglaDigits::numberFormat($warehouseStock) }}</b>
        </div>
        <div>
            <span>{{ __('Total stock') }}</span>
            <b>{{ BanglaDigits::numberFormat((int) $product->stock) }}</b>
        </div>
    </div>

    @if ($product->reorder_level > 0 || $low)
        <div class="zz-stock-report-card-meta">
            @if ($product->reorder_level > 0)
                <span>{{ __('Reorder Level') }}: {{ BanglaDigits::numberFormat((int) $product->reorder_level) }}</span>
            @endif
            @if ($low)
                <span class="zz-stock-report-card-low">{{ __('Low stock') }}</span>
            @endif
        </div>
    @endif
</div>
