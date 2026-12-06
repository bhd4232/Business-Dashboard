@php
    $d = \App\Filament\Resources\Expenses\Support\ExpenseViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Amount') }}</span>
        <b>{{ $d['amount'] }}</b>
        <small>{{ __('Paid from account') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Category') }}</span>
        <b>{{ $d['category'] }}</b>
        <small>{{ __('Expense date') }} {{ $d['date'] }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Account') }}</span>
        <b>{{ $d['account'] }}</b>
        <small>{{ __('Money out') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Supplier') }}</span>
        <b>{{ $d['supplier'] ?: '—' }}</b>
        <small>{{ $d['supplierCost'] ? __($d['supplierCost']) : __('No supplier cost') }}</small>
    </div>
</div>
