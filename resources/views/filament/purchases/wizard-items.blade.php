{{--
    Create purchase, step Items (owner request 2026-11-05, design Option B): the running count under the product cards.
    Reads the wizard's form state through the page (CreatePurchase::formSummary()). CSS: theme.css (.zz-pw-*).
--}}
@php
    $d = \App\Filament\Resources\Purchases\Support\PurchaseWizardData::forForm($getLivewire(), $getContainer());
@endphp

<div class="zz-pv zz-pw-strip">
    @if ($d['itemCount'] === 0)
        <span class="zz-pw-strip-empty">{{ __('No products yet. Search above to add the first one.') }}</span>
    @else
        <span>{{ __(':count items', ['count' => \App\Support\BanglaDigits::numberFormat($d['itemCount'])]) }} &middot; {{ __(':count pcs', ['count' => \App\Support\BanglaDigits::numberFormat($d['pieces'])]) }}</span>
        <span class="zz-pw-strip-total">{{ __('Items so far') }} <b>{{ $d['subtotal'] }}</b></span>
    @endif
</div>
