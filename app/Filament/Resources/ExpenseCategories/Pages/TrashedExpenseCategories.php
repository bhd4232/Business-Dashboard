<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Expense categories nothing relies on, moved to Trash (owner rule 2026-11-06: a category used by an expense, scan or voucher is never deleted).
 */
class TrashedExpenseCategories extends TrashedRecords
{
    protected static string $resource = ExpenseCategoryResource::class;
}
