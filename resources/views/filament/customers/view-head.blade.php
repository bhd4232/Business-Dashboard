{{--
    Customer page, top card (owner request 2026-11-06, redesign): avatar, name, status chips, how long they have been a
    customer and the quick contact buttons. The money cards sit right below it (CustomerPurchaseSummaryWidget). CSS:
    theme.css (.zz-cv-*, with the colour tokens of .zz-pv).
--}}
@php
    $d = \App\Filament\Resources\Customers\Support\CustomerViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-cv-head">
    <div class="zz-cv-av" aria-hidden="true">{{ $d['initials'] }}</div>

    <div class="zz-cv-id">
        <h2>{{ $d['name'] }}</h2>
        <p class="zz-cv-sub">
            {{ $d['phone'] ?: '—' }}
            @if ($d['since']) &middot; {{ __('Customer since :date', ['date' => $d['since']]) }} @endif
            @if ($d['lastOrder']) &middot; {{ __('Last order :date', ['date' => $d['lastOrder']]) }} @endif
        </p>
        <div class="zz-cv-chips">
            <span class="zz-pe-chip zz-pe-chip-{{ $d['isActive'] ? 'ok' : 'bad' }}">{{ $d['isActive'] ? __('Active') : __('Inactive') }}</span>
            <span class="zz-pe-chip">{{ $d['type'] }}</span>
            @if ($d['source'])
                <span class="zz-pe-chip">{{ $d['source'] }}</span>
            @endif
            @if ($d['risk']['evaluated'])
                <span class="zz-pe-chip zz-pe-chip-{{ $d['risk']['tone'] }}">{{ $d['risk']['label'] }}</span>
            @endif
        </div>
    </div>

    @if ($d['telUrl'] || $d['whatsappUrl'] || $d['mailUrl'])
        <div class="zz-cv-acts">
            @if ($d['telUrl'])
                <a href="{{ $d['telUrl'] }}" class="zz-cv-btn"><x-filament::icon icon="heroicon-o-phone" class="zz-cv-i" />{{ __('Call') }}</a>
            @endif
            @if ($d['whatsappUrl'])
                <a href="{{ $d['whatsappUrl'] }}" target="_blank" rel="noopener" class="zz-cv-btn zz-cv-btn-ok"><x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-cv-i" />{{ __('WhatsApp') }}</a>
            @endif
            @if ($d['mailUrl'])
                <a href="{{ $d['mailUrl'] }}" class="zz-cv-btn"><x-filament::icon icon="heroicon-o-envelope" class="zz-cv-i" />{{ __('Email') }}</a>
            @endif
        </div>
    @endif
</div>
