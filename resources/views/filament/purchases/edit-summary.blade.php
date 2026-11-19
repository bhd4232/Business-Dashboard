{{--
    Edit purchase, Payment card (owner request 2026-11-05, redesign): the live sums under the Discount / VAT / Paid boxes,
    the paid share and what is still due. Reads the form state through the page (EditPurchase::formSummary()).
    CSS: theme.css (.zz-pw-sum, .zz-pw-paid — shared with the create wizard's Review step).
--}}
@php
    $d = \App\Filament\Resources\Purchases\Support\PurchaseWizardData::forForm($getLivewire(), $getContainer());
@endphp

<div class="zz-pv zz-pe-summary">
    <div class="zz-pw-sum">
        <div><span>{{ __('Items') }}</span><b>{{ $d['subtotal'] }}</b></div>
        <div><span>{{ __('China to BD costs') }}</span><b>{{ $d['costTotal'] }}</b></div>
        <div><span>{{ __('Discount') }}</span><b>- {{ $d['discount'] }}</b></div>
        <div><span>{{ __('VAT') }}</span><b>+ {{ $d['vat'] }}</b></div>
        <div class="zz-pw-sum-total"><span>{{ __('Total') }}</span><b>{{ $d['total'] }}</b></div>
    </div>

    <div class="zz-pw-paid" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $d['paidPercent'] }}" aria-label="{{ __('Paid share') }}">
        <i style="width: {{ $d['paidPercent'] }}%"></i>
    </div>
    <div class="zz-pw-paid-text">
        <span>{{ __(':percent% paid', ['percent' => \App\Support\BanglaDigits::localize((string) $d['paidPercent'])]) }} &middot; {{ __('Paid') }} {{ $d['paid'] }}</span>
        <span>{{ __('Due') }} <b>{{ $d['due'] }}</b></span>
    </div>
    <p class="zz-pw-landed">{{ __('Landed cost total') }} {{ $d['landed'] }}</p>
</div>
