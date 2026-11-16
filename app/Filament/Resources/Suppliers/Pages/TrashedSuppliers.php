<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Suppliers\SupplierResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted suppliers. Their purchases, payments and balance are not touched while they are here; Restore brings the supplier back as they were (owner request 2026-11-01, docs/delete-and-trash-plan.md T4a).
 */
class TrashedSuppliers extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => SupplierResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => SupplierResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => SupplierResource::canForceDelete($record)),
        ]);
    }
}
