<?php

namespace App\Filament\Resources\Expenses\Support;

use App\Models\Expense;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use Illuminate\Support\Str;

class ExpenseViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Expense $expense): array
    {
        $supplierCost = $expense->supplier_cost_type
            ? (Expense::SUPPLIER_COST_TYPES[$expense->supplier_cost_type] ?? $expense->supplier_cost_type)
            : null;

        return [
            'number' => $expense->expense_number,
            'category' => $expense->category?->name ?: __('No category'),
            'account' => $expense->account?->name ?: __('No account'),
            'date' => LocalTime::date($expense->expense_date),
            'amount' => MoneyFormatter::screenCurrency((float) $expense->amount, 'BDT'),
            'reference' => $expense->reference,
            'supplier' => $expense->supplier?->name,
            'supplierCost' => $supplierCost,
            'note' => $expense->note,
            'notePreview' => $expense->note ? Str::limit($expense->note, 160) : null,
            'hasScan' => $expense->expense_scan_id !== null,
        ];
    }
}
