<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Expense categories nothing relies on, moved to Trash (owner rule 2026-11-06: a category used by an expense, scan or voucher is never deleted).
 */
class TrashedExpenseCategories extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = ExpenseCategoryResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => ExpenseCategoryResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => ExpenseCategoryResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => ExpenseCategoryResource::canForceDelete($record)),
        ]);
    }
}
