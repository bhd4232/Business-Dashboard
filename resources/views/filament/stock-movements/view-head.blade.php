@php
    use App\Models\StockMovement;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;

    $movement = $getLivewire()->getRecord();
    $impact = (int) $movement->signed_quantity;
    $typeLabel = __(StockMovement::TYPES[$movement->type] ?? (string) $movement->type);
    $tone = match ($movement->type) {
        'sale', 'damage' => 'bad',
        'adjustment' => 'warn',
        default => 'ok',
    };
    $variant = $movement->productVariant?->label();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-movement-media">
        <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Stock movement') }} #{{ $movement->getKey() }}</p>
        <h2>{{ $movement->product?->name ?: __('Product') }}</h2>
        <p class="zz-pd-sub">
            {{ $movement->warehouse?->name ?: '—' }}
            @if ($variant)
                · {{ $variant }}
            @endif
        </p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ $typeLabel }}</span>
            <span class="zz-pd-chip">{{ BanglaDigits::localize(sprintf('%+d', $impact)) }}</span>
            <span class="zz-pd-chip">{{ LocalTime::dateTime($movement->created_at, '—') }}</span>
        </div>
    </div>
</div>
