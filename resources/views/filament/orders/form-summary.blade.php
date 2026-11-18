{{--
    New order / Edit order, Payment card (owner request 2026-11-05, redesign): the live sums under the Advance box, the
    paid share and what the customer still owes (the amount the courier collects). Reads the form state through the page
    (formSummary()). CSS: theme.css (.zz-pw-sum, .zz-pw-paid — shared with the Purchase pages).
--}}
@php
    $d = \App\Filament\Resources\Orders\Support\OrderFormData::forForm($getLivewire(), $getContainer());
@endphp

<div class="zz-pv zz-pe-summary">
    <div class="zz-pw-sum">
        <div><span>{{ __('Products') }}</span><b>{{ $d['subtotal'] }}</b></div>
        @if ($d['discountRaw'] > 0)
            <div><span>{{ __('Discount') }}</span><b>- {{ $d['discount'] }}</b></div>
        @endif
        @if ($d['vatRaw'] > 0)
            <div><span>{{ __('VAT') }}</span><b>+ {{ $d['vat'] }}</b></div>
        @endif
        <div><span>{{ __('Shipping Fee') }}</span><b>+ {{ $d['shipping'] }}</b></div>
        @if ($d['packagingRaw'] > 0)
            <div><span>{{ __('Packaging charge') }}</span><b>+ {{ $d['packaging'] }}</b></div>
        @endif
        <div class="zz-pw-sum-total"><span>{{ __('Grand total') }}</span><b>{{ $d['total'] }}</b></div>
    </div>

    <div class="zz-pw-paid" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $d['paidPercent'] }}" aria-label="{{ __('Paid share') }}">
        <i style="width: {{ $d['paidPercent'] }}%"></i>
    </div>
    <div class="zz-pw-paid-text">
        <span>{{ __(':percent% paid', ['percent' => \App\Support\BanglaDigits::localize((string) $d['paidPercent'])]) }} &middot; {{ __('Paid') }} {{ $d['paid'] }}</span>
        <span>{{ __('Due') }} <b>{{ $d['due'] }}</b></span>
    </div>
</div>
