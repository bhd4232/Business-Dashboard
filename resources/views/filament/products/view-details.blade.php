@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-cube" class="zz-pd-hi" />
            {{ __('Product details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Category') }}</dt><dd>{{ $d['category'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Brand') }}</dt><dd>{{ $d['brand'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Unit') }}</dt><dd>{{ $d['unit'] }}</dd></div>
            <div><dt>{{ __('Barcode') }}</dt><dd>{{ $d['barcode'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Main supplier') }}</dt><dd>{{ $d['supplier'] ?: '—' }}</dd></div>
            <div><dt>{{ __('HS Code') }}</dt><dd>{{ $d['hsCode'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Pcs per carton') }}</dt><dd>{{ $d['pcsPerCarton'] ? \App\Support\BanglaDigits::localize((string) $d['pcsPerCarton']) : '—' }}</dd></div>
            <div><dt>{{ __('Weight (kg)') }}</dt><dd>{{ $d['weight'] !== null ? \App\Support\BanglaDigits::localize($d['weight']).' kg' : ($d['variantWeights'] ? __('Set on each variation') : '—') }}</dd></div>
            <div><dt>{{ __('VAT Rate') }}</dt><dd>{{ $d['vatRate'] }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-building-storefront" class="zz-pd-hi" />
            {{ __('Wholesale & reseller') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Minimum order quantity (MOQ)') }}</dt><dd>{{ \App\Support\BanglaDigits::localize((string) $d['moq']) }}</dd></div>
            <div><dt>{{ __('Pre-order') }}</dt><dd>{{ $d['isPreorder'] ? __('Enabled') : __('Off') }}</dd></div>
            @if ($d['isPreorder'])
                <div><dt>{{ __('Pre-order advance') }}</dt><dd>{{ \App\Support\BanglaDigits::localize((string) $d['preorderAdvance']) }}%</dd></div>
            @endif
            <div>
                <dt>{{ __('Reseller wholesale rate') }}</dt>
                <dd>{{ $d['hasVariants'] ? __('Per variation') : ($d['resellerWholesale'] ?: '—') }}</dd>
            </div>
            <div><dt>{{ __('Suggested selling price for resellers') }}</dt><dd>{{ $d['resellerSuggested'] }}</dd></div>
        </dl>

        <div class="zz-pd-subhead">
            <span>{{ __('Tiered prices') }}</span>
            @if ($d['tierCount'] > 0)
                <span class="zz-pd-count">{{ \App\Support\BanglaDigits::localize((string) $d['tierCount']) }}</span>
            @endif
        </div>
        @if ($d['tiers'] !== [])
            <ul class="zz-pd-tiers">
                @foreach ($d['tiers'] as $tier)
                    <li>
                        <span>{{ __('From :count', ['count' => \App\Support\BanglaDigits::localize((string) $tier['min_qty'])]) }}</span>
                        <b>{{ \App\Support\MoneyFormatter::screenCurrency($tier['price'], 'BDT') }}</b>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="zz-pd-empty">{{ __('No tiered prices.') }}</p>
        @endif
    </section>
</div>
