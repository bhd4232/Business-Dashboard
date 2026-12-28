@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-reseller-rel-card">
    <div class="zz-reseller-rel-card-top">
        <div>
            <b>{{ $record->name }}</b>
            <small>{{ $record->sku ?: '—' }}</small>
        </div>
        <span class="zz-reseller-rel-status">{{ $record->pivot?->is_active ? __('Shown') : __('Hidden') }}</span>
    </div>
    <div class="zz-reseller-rel-card-meta">
        <span>{{ MoneyFormatter::screenCurrency((float) $record->sale_price, 'BDT') }}</span>
    </div>
</div>
