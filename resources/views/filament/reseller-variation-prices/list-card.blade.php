@php
    use App\Filament\Resources\ResellerVariationPrices\ResellerVariationPriceResource;
    use App\Support\MoneyFormatter;

    $editable = ResellerVariationPriceResource::canEditPrices();
@endphp

<div class="zz-price-card">
    <div class="zz-price-card-top">
        <label class="zz-price-card-select">
            <input
                type="checkbox"
                class="fi-ta-record-checkbox fi-checkbox-input"
                value="{{ $record->getKey() }}"
                x-on:click="toggleSelectedRecord(@js($record->getKey()))"
                x-bind:checked="isRecordSelected(@js($record->getKey())) ? 'checked' : null"
                aria-label="{{ __('Select') }}"
            >
        </label>
        <div class="zz-price-card-identity">
            <b>{{ $record->product?->name ?: '—' }}</b>
            <span>{{ $record->label() ?: '—' }}@if ($record->sku) · {{ $record->sku }}@endif</span>
        </div>
        <b class="zz-price-card-sale">{{ MoneyFormatter::screenCurrency($record->baseSalePrice()) }}</b>
    </div>

    <div class="zz-price-card-fields">
        <label>
            <span>{{ __('Reseller wholesale rate') }}</span>
            <input
                type="number"
                step="0.01"
                min="0"
                value="{{ $record->reseller_wholesale_rate }}"
                placeholder="{{ __('Not set') }}"
                wire:change="updatePhonePrice({{ $record->getKey() }}, 'reseller_wholesale_rate', $event.target.value)"
                @disabled(! $editable)
            >
        </label>
        <label>
            <span>{{ __('Suggested selling price') }}</span>
            <input
                type="number"
                step="0.01"
                min="0"
                value="{{ $record->reseller_suggested_price }}"
                placeholder="{{ __('Not set') }}"
                wire:change="updatePhonePrice({{ $record->getKey() }}, 'reseller_suggested_price', $event.target.value)"
                @disabled(! $editable)
            >
        </label>
    </div>
</div>
