{{--
    New order / Edit order, under the item cards (owner request 2026-11-05, redesign): how many products and pieces the
    order has and their worth before discount, VAT and shipping. CSS: theme.css (.zz-pw-strip, shared with the Purchase pages).
--}}
@php
    $d = \App\Filament\Resources\Orders\Support\OrderFormData::forForm($getLivewire(), $getContainer());
@endphp

<div class="zz-pv">
    @if ($d['itemCount'] > 0)
        <div class="zz-pw-strip">
            <span>{{ __(':count items', ['count' => $d['itemCount']]) }} &middot; {{ __(':count pcs', ['count' => \App\Support\BanglaDigits::numberFormat($d['pieces'])]) }}</span>
            <span class="zz-pw-strip-total">{{ __('Products') }} <b>{{ $d['subtotal'] }}</b></span>
        </div>
    @else
        <div class="zz-pw-strip zz-pw-strip-empty">{{ __('Pick a product above to start the order.') }}</div>
    @endif
</div>
