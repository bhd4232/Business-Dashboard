@php
    use Illuminate\Support\Str;

    $transfer = $record;
    $from = $transfer->warehouse;
    $to = $transfer->transferIn?->warehouse;
    $quantity = abs((int) $transfer->quantity);
    $variant = $transfer->productVariant?->label();
@endphp

<div class="zz-transfer-card">
    <div class="zz-transfer-card-top">
        <div class="zz-transfer-card-media">
            <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-5 w-5" />
        </div>
        <div class="zz-transfer-card-identity">
            <b>{{ $transfer->product?->name ?: __('Product') }}</b>
            <span>{{ $variant ?: ($transfer->product?->sku ?: '—') }}</span>
        </div>
        <span class="zz-transfer-card-date">{{ $transfer->created_at?->format('d M Y H:i') ?: '—' }}</span>
    </div>

    <div class="zz-transfer-card-flow">
        <span>{{ $from?->name ?: '—' }}</span>
        <x-filament::icon icon="heroicon-o-arrow-right" class="zz-transfer-card-arrow" />
        <span>{{ $to?->name ?: '—' }}</span>
    </div>

    <div class="zz-transfer-card-bottom">
        <span>{{ __('Quantity') }} <b>{{ $quantity }}</b></span>
        @if ($transfer->note)
            <span>{{ Str::limit($transfer->note, 90) }}</span>
        @endif
    </div>
</div>
