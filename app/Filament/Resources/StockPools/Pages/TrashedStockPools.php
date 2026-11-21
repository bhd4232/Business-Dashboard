<?php

namespace App\Filament\Resources\StockPools\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StockPools\StockPoolResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted stock pools. A pool here has no products in it (each went back to its own stock); Restore links
 * the remembered ones again, unless the source product is gone or has joined another pool (owner request
 * 2026-11-01, docs/delete-and-trash-plan.md T5a).
 */
class TrashedStockPools extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = StockPoolResource::class;

    public function getTitle(): string
    {
        return __('Shared stock pools trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => StockPoolResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => StockPoolResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => StockPoolResource::canForceDelete($record)),
        ]);
    }
}
