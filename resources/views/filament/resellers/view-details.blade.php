@php
    $d = \App\Filament\Resources\Resellers\Support\ResellerViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-user" class="zz-pd-hi" />
            {{ __('Applicant') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Name') }}</dt><dd>{{ $d['name'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $d['phone'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Email') }}</dt><dd>{{ $d['email'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Applied') }}</dt><dd>{{ $d['applied'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Active') }}</dt><dd>{{ $d['active'] ? __('Yes') : __('No') }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-building-storefront" class="zz-pd-hi" />
            {{ __('Store') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Business / shop name') }}</dt><dd>{{ $d['business'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Reseller level') }}</dt><dd>{{ $d['level'] ?: __('No level') }}</dd></div>
            <div><dt>{{ __('Store URL') }}</dt><dd>@if ($d['storeUrl'])<a href="{{ $d['storeUrl'] }}" target="_blank" rel="noopener">{{ $d['storeUrl'] }}</a>@else—@endif</dd></div>
            <div><dt>{{ __('Store URL slug') }}</dt><dd>{{ $d['slug'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Custom domain') }}</dt><dd>{{ $d['customDomain'] ?: '—' }}</dd></div>
        </dl>
    </section>
</div>

@if ($d['rejectionReason'])
    <details class="zz-pv zz-pd-fold zz-pd-fold-note" open>
        <summary>
            <span class="zz-pd-h"><x-filament::icon icon="heroicon-o-x-circle" class="zz-pd-hi" />{{ __('Rejection reason') }}</span>
            <x-filament::icon icon="heroicon-o-chevron-down" class="zz-pd-fold-chevron" />
        </summary>
        <div class="zz-pd-fold-body">{{ $d['rejectionReason'] }}</div>
    </details>
@endif

@if ($d['note'])
    <details class="zz-pv zz-pd-fold zz-pd-fold-note" open>
        <summary>
            <span class="zz-pd-h"><x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-pd-hi" />{{ __('Application note') }}</span>
            <x-filament::icon icon="heroicon-o-chevron-down" class="zz-pd-fold-chevron" />
        </summary>
        <div class="zz-pd-fold-body">{{ $d['note'] }}</div>
    </details>
@endif
