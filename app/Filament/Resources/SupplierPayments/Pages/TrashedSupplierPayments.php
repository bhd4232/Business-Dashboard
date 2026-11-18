<?php

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted supplier payments. Moving one to Trash takes its money off the account and puts the amount back on the supplier's payable; Restore books it again, unless that would make the account balance negative.
 */
class TrashedSupplierPayments extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierPaymentResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => SupplierPaymentResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => SupplierPaymentResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => SupplierPaymentResource::canForceDelete($record)),
        ]);
    }
}
