@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

@if ($d['variants'] !== [])
    <div class="zz-pv zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-squares-2x2" class="zz-pd-hi" />
            {{ __('Variations') }}
            <span class="zz-pd-count">{{ \App\Support\BanglaDigits::localize((string) count($d['variants'])) }}</span>
        </h3>
        <div class="zz-pd-variants">
            <div class="zz-pd-variant-head">
                <span>{{ __('Variant') }}</span>
                <span>{{ __('SKU') }}</span>
                <span>{{ __('Sale price') }}</span>
                <span>{{ __('Stock') }}</span>
                <span>{{ __('Weight') }}</span>
                <span>{{ __('Status') }}</span>
            </div>
            @foreach ($d['variants'] as $variant)
                <div class="zz-pd-variant-row">
                    <span class="zz-pd-variant-label">{{ $variant['label'] }}</span>
                    <span>{{ $variant['sku'] }}</span>
                    <b>{{ $variant['price'] }}</b>
                    <span class="{{ $variant['stock'] <= 0 ? 'zz-pd-low' : '' }}">{{ \App\Support\BanglaDigits::localize((string) $variant['stock']) }}</span>
                    <span class="zz-pd-variant-weight">{{ $variant['weight'] !== null ? \App\Support\BanglaDigits::localize($variant['weight']).' kg' : '—' }}</span>
                    <span class="zz-pd-chip zz-pd-chip-{{ $variant['active'] ? 'ok' : 'bad' }}">
                        {{ $variant['active'] ? __('Active') : __('Inactive') }}
                    </span>
                </div>
            @endforeach
        </div>
    </div>
@endif
