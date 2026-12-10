<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Purchases\PurchaseResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted purchases. While a purchase is here its goods are out of stock and its amount is out of the
 * supplier's balance (as when it was deleted for good); Restore puts both back (owner request 2026-11-01,
 * docs/delete-and-trash-plan.md T5a).
 */
class TrashedPurchases extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = PurchaseResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => PurchaseResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => PurchaseResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => PurchaseResource::canForceDelete($record)),
        ]);
    }
}
