@php
    $supplier = $getLivewire()->getRecord();
    $accountBalance = $supplier->hasConsignmentAccount() ? $supplier->accountStatement()->balance() : null;
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-supplier-media">
        <x-filament::icon icon="heroicon-o-building-storefront" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $supplier->company_name ?: __('Supplier') }}</p>
        <h2>{{ $supplier->name }}</h2>
        <p class="zz-pd-sub">{{ $supplier->phone ?: '—' }}@if ($supplier->email) · {{ $supplier->email }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $supplier->is_active ? 'ok' : 'bad' }}">{{ $supplier->is_active ? __('Active') : __('Inactive') }}</span>
            <span class="zz-pd-chip">{{ __('Balance') }} {{ \App\Support\MoneyFormatter::currency((float) $supplier->current_balance, 'BDT') }}</span>
            @if ($accountBalance !== null)
                <span class="zz-pd-chip {{ $accountBalance > 0 ? 'zz-pd-chip-warn' : '' }}">{{ __('Supplier account') }} {{ \App\Support\MoneyFormatter::currency($accountBalance, 'BDT') }}</span>
            @endif
        </div>
    </div>
</div>
