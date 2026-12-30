@php
    use App\Models\StockMovement;
    use App\Support\BanglaDigits;
    use App\Support\LocalTime;
    use Illuminate\Support\Str;

    $movement = $record;
    $impact = (int) $movement->signed_quantity;
    $typeLabel = __(StockMovement::TYPES[$movement->type] ?? (string) $movement->type);
    $typeTone = match ($movement->type) {
        'sale', 'damage' => 'is-out',
        'adjustment' => 'is-warn',
        default => 'is-in',
    };
    $variant = $movement->productVariant?->label();
@endphp

<div class="zz-movement-card">
    <div class="zz-movement-card-top">
        <div class="zz-movement-card-media">
            <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-5 w-5" />
        </div>
        <div class="zz-movement-card-identity">
            <b>{{ $movement->product?->name ?: __('Product') }}</b>
            <span>{{ $variant ?: ($movement->product?->sku ?: '—') }}</span>
        </div>
        <span class="zz-movement-card-type {{ $typeTone }}">{{ $typeLabel }}</span>
    </div>

    <div class="zz-movement-card-meta">
        <span>{{ $movement->warehouse?->name ?: '—' }}</span>
        <span>{{ LocalTime::dateTime($movement->created_at, '—') }}</span>
    </div>

    <div class="zz-movement-card-impact-row">
        <span class="zz-movement-card-impact {{ $impact < 0 ? 'is-out' : 'is-in' }}">{{ BanglaDigits::localize(sprintf('%+d', $impact)) }}</span>
        <span>{{ __('Stock impact') }}</span>
    </div>

    @if ($movement->reason)
        <p class="zz-movement-card-reason">{{ Str::limit(StockMovement::textForScreen($movement->reason), 120) }}</p>
    @endif

    @if ($movement->damage_source)
        <div class="zz-movement-card-meta">
            <span>{{ StockMovement::damageSources()[$movement->damage_source] ?? $movement->damage_source }}</span>
        </div>
    @endif
</div>
