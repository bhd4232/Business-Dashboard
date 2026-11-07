{{-- Purchase page, note (owner request 2026-11-05): last block of the main column, on the phone too. Hidden when empty. --}}
@php
    $d = $getLivewire()->purchaseView();
@endphp

@if ($d['note'])
    <section class="zz-pv-card">
        <h3 class="zz-pv-h"><span class="zz-pv-tile"><x-filament::icon icon="heroicon-o-document-text" class="zz-pv-i" /></span>{{ __('Note') }}</h3>
        <p class="zz-pv-notetext">{{ $d['note'] }}</p>
    </section>
@endif
