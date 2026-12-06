<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted expenses (owner request 2026-11-01). Restoring one puts its money
 * movement back on the account, unless that would make the balance negative.
 */
class TrashedExpenses extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = ExpenseResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => ExpenseResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => ExpenseResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => ExpenseResource::canForceDelete($record)),
        ]);
    }
}
