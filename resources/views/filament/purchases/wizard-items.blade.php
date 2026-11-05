{{--
    Create purchase, step Items (owner request 2026-11-05, design Option B): the running count under the product cards.
    Reads the wizard's form state through the page (CreatePurchase::wizardSummary()). CSS: theme.css (.zz-pw-*).
--}}
@php
    $d = $getLivewire()->wizardSummary();
@endphp

<div class="zz-pv zz-pw-strip">
    @if ($d['itemCount'] === 0)
        <span class="zz-pw-strip-empty">{{ __('No products yet. Search above to add the first one.') }}</span>
    @else
        <span>{{ __(':count items', ['count' => $d['itemCount']]) }} &middot; {{ __(':count pcs', ['count' => number_format($d['pieces'])]) }}</span>
        <span class="zz-pw-strip-total">{{ __('Items so far') }} <b>{{ $d['subtotal'] }}</b></span>
    @endif
</div>
