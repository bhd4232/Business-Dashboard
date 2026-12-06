<?php

namespace App\Filament\Resources\SupplierAccountAdjustments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted supplier account entries. An entry in Trash is out of the supplier's account; Restore puts it back. Owner request 2026-11-01, docs/delete-and-trash-plan.md T9.
 */
class TrashedSupplierAccountAdjustments extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierAccountAdjustmentResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('primary')
                ->authorize(fn (Model $record): bool => SupplierAccountAdjustmentResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => SupplierAccountAdjustmentResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => SupplierAccountAdjustmentResource::canForceDelete($record)),
        ]);
    }
}
