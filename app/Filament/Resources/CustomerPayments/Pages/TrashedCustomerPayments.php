<?php

namespace App\Filament\Resources\CustomerPayments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerPayments\CustomerPaymentResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted customer payments. Moving one to Trash takes its money off the account and puts the amount back on the customer's due; Restore books it again.
 */
class TrashedCustomerPayments extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerPaymentResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => CustomerPaymentResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => CustomerPaymentResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => CustomerPaymentResource::canForceDelete($record)),
        ]);
    }
}
