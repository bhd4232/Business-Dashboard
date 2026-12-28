@php
    use App\Models\MetaAudience;
    use App\Support\BanglaDigits;

    $subtype = match ($record->subtype) {
        MetaAudience::SUBTYPE_WEBSITE => __('Website'),
        MetaAudience::SUBTYPE_LOOKALIKE => __('Lookalike'),
        default => (string) $record->subtype,
    };
    $delivery = $record->delivery_status ? __(ucfirst($record->delivery_status)) : null;
    $deliveryTone = match ($record->delivery_status) {
        'active', 'ready' => 'ok',
        'inactive', 'unavailable' => 'bad',
        default => 'plain',
    };
    $origin = $record->subtype === MetaAudience::SUBTYPE_WEBSITE
        ? 'Pixel '.($record->pixel_id ?? '-')
        : ($record->originAudience?->name ?? $record->origin_audience_meta_id ?? '-');
@endphp

<div class="zz-audience-card">
    <div class="zz-audience-top">
        <div class="zz-audience-identity">
            <b>{{ $record->name }}</b>
        </div>
        <span class="zz-audience-type zz-audience-type-{{ $record->subtype === MetaAudience::SUBTYPE_LOOKALIKE ? 'lookalike' : 'website' }}">{{ $subtype }}</span>
    </div>

    <div class="zz-audience-metrics">
        <div>
            <span>{{ __('Approx. Size') }}</span>
            <b>{{ BanglaDigits::localize($record->approximateSizeLabel()) }}</b>
        </div>
        <div>
            <span>{{ __('Last Synced') }}</span>
            <b>{{ $record->last_synced_at ? BanglaDigits::localize($record->last_synced_at->diffForHumans()) : __('never') }}</b>
        </div>
    </div>

    <div class="zz-audience-foot">
        <span class="zz-audience-origin">{{ __('Origin') }}: {{ $origin }}</span>
        @if ($delivery)
            <span class="zz-audience-delivery zz-audience-delivery-{{ $deliveryTone }}">{{ $delivery }}</span>
        @endif
    </div>
</div>
