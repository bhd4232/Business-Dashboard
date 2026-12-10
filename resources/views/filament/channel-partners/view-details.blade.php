@php
    use App\Models\ChannelPartner;

    $partner = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-identification" class="zz-pd-hi" />
            {{ __('Partner details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('NID / Passport (Partner ID)') }}</dt><dd>{{ $partner->partnerId() ?: '—' }}</dd></div>
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $partner->phone ?: '—' }}</dd></div>
            <div><dt>{{ __('Status') }}</dt><dd>{{ $partner->is_active ? __('Active') : __('Inactive') }}</dd></div>
            <div><dt>{{ __('Address') }}</dt><dd>{{ $partner->address ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-banknotes" class="zz-pd-hi" />
            {{ __('Payment account') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Payment Method') }}</dt><dd>{{ $partner->payment_method ? __(ChannelPartner::PAYMENT_METHODS[$partner->payment_method] ?? $partner->payment_method) : '—' }}</dd></div>
            <div><dt>{{ __('Account / wallet number') }}</dt><dd>{{ $partner->account_number ?: '—' }}</dd></div>
            <div><dt>{{ __('Account name') }}</dt><dd>{{ $partner->account_name ?: '—' }}</dd></div>
            <div><dt>{{ __('Bank name') }}</dt><dd>{{ $partner->bank_name ?: '—' }}</dd></div>
            <div><dt>{{ __('Branch') }}</dt><dd>{{ $partner->bank_branch ?: '—' }}</dd></div>
        </dl>
    </section>

    @if (filled($partner->notes))
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
                {{ __('Notes') }}
            </h3>
            <p class="zz-pd-description">{{ $partner->notes }}</p>
        </section>
    @endif
</div>
