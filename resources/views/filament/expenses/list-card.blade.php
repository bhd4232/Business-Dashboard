@php
    use App\Models\Expense;
    use App\Support\MoneyFormatter;

    $expense = $record;
    $supplier = $expense->supplier?->name;
    $costType = $expense->supplier_cost_type
        ? (Expense::SUPPLIER_COST_TYPES[$expense->supplier_cost_type] ?? $expense->supplier_cost_type)
        : null;
@endphp

<div class="zz-expense-card">
    <div class="zz-expense-card-top">
        <div class="zz-expense-card-identity">
            <b>{{ $expense->expense_number }}</b>
            <span>{{ \App\Support\LocalTime::date($expense->expense_date) }} · {{ $expense->category?->name ?: __('No category') }}</span>
        </div>
        @if ($expense->trashed())
            <span class="zz-expense-card-status zz-expense-card-status-bad">{{ __('Deleted') }}</span>
        @endif
    </div>

    <div class="zz-expense-card-meta">
        <span class="zz-expense-card-chip">{{ $expense->account?->name ?: __('No account') }}</span>
        @if ($supplier)
            <span class="zz-expense-card-chip">{{ $supplier }}@if ($costType) · {{ __($costType) }} @endif</span>
        @endif
        @if ($expense->reference)
            <span class="zz-expense-card-chip">{{ $expense->reference }}</span>
        @endif
    </div>

    @if ($expense->note)
        <div class="zz-expense-card-note">{{ $expense->note }}</div>
    @endif

    <div class="zz-expense-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) $expense->amount, 'BDT') }}</b>
        <span>{{ __('Paid from account') }}</span>
    </div>
</div>
