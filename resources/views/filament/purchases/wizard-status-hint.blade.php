{{-- Create purchase, Review step: says what the chosen status does to stock (owner request 2026-11-05). --}}
@php
    $d = $getLivewire()->formSummary();
@endphp

<p class="zz-pw-hint">
    @if ($d['status'] === 'received')
        <b>{{ __('Received') }}</b> {{ __('adds :count pcs to stock when you create the purchase.', ['count' => \App\Support\BanglaDigits::numberFormat($d['pieces'])]) }}
    @else
        <b>{{ __('Draft') }}</b> {{ __('keeps stock as it is. You can mark it as received later.') }}
    @endif
</p>
