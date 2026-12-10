@php
    $d = \App\Filament\Resources\Suppliers\Support\SupplierViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-building-storefront" class="zz-pd-hi" />
            {{ __('Supplier') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Name') }}</dt><dd>{{ $d['name'] }}</dd></div>
            <div><dt>{{ __('Company') }}</dt><dd>{{ $d['company'] }}</dd></div>
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $d['phone'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Email') }}</dt><dd>{{ $d['email'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Active') }}</dt><dd>{{ $d['active'] ? __('Yes') : __('No') }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-map-pin" class="zz-pd-hi" />
            {{ __('Address') }}
        </h3>
        @if ($d['address'])
            <p class="zz-supplier-address">{{ $d['address'] }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No address.') }}</p>
        @endif
    </section>
</div>
