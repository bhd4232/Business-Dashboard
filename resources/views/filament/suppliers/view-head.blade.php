@php
    $supplier = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-supplier-media">
        <x-filament::icon icon="heroicon-o-building-storefront" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $supplier->company_name ?: __('Supplier') }}</p>
        <h2>{{ $supplier->name }}</h2>
        <p class="zz-pd-sub">{{ $supplier->phone ?: '—' }}@if ($supplier->email) · {{ $supplier->email }} @endif</p>
        {{-- The balances sit in the fact boxes right below; only a supplier that is switched off is marked here. --}}
        @if (! $supplier->is_active)
            <div class="zz-pd-chips"><span class="zz-pd-chip zz-pd-chip-bad">{{ __('Inactive') }}</span></div>
        @endif
    </div>
</div>
