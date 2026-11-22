@php
    use App\Models\Offer;
    use App\Services\OfferPricingService;
    use App\Support\MoneyFormatter;

    $offer = $record;
    $type = __(Offer::TYPES[$offer->type] ?? (string) $offer->type);
    $kind = $offer->isCollection() ? __(Offer::COLLECTION_KINDS[$offer->collection_kind] ?? (string) $offer->collection_kind) : null;
    $status = __(Offer::STATUSES[$offer->status] ?? (string) $offer->status);
    $price = $offer->isCollection() ? '—' : MoneyFormatter::currency(app(OfferPricingService::class)->finalPrice($offer));
@endphp

<div class="zz-offer-card">
    <div class="zz-offer-card-top">
        <div class="zz-offer-card-media">
            <x-filament::icon icon="heroicon-o-gift" class="h-5 w-5" />
        </div>
        <div class="zz-offer-card-identity">
            <b>{{ $offer->title }}</b>
            <span>{{ $type }}@if ($kind) · {{ $kind }}@endif</span>
            @if ($offer->company)
                <span>{{ $offer->company->name }}</span>
            @endif
        </div>
        <span class="zz-offer-card-status {{ $offer->status === Offer::STATUS_PUBLISHED ? 'is-ok' : ($offer->status === Offer::STATUS_ARCHIVED ? 'is-plain' : 'is-warn') }}">{{ $status }}</span>
    </div>

    <div class="zz-offer-card-metrics">
        <div>
            <span>{{ __('Price') }}</span>
            <b>{{ $price }}</b>
        </div>
        <div>
            <span>{{ __('Products') }}</span>
            <b>{{ $offer->items_count }}</b>
        </div>
    </div>

    <div class="zz-offer-card-meta">
        @if ($offer->ends_at)
            <span>{{ __('Ends at') }} {{ $offer->ends_at->format('d M Y H:i') }}</span>
        @endif
        @if ($offer->is_ai_generated)
            <span>{{ __('AI generated') }}</span>
        @endif
    </div>

    @if ($offer->trashed())
        <div class="zz-offer-card-trash">{{ __('Moved to trash at') }} {{ $offer->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
