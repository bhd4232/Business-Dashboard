<?php

namespace App\Filament\Resources\InvestorDrafts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\InvestorDrafts\InvestorDraftResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Investor drafts that were discarded (owner answer 2026-11-07): restore one, or delete it for good. */
class TrashedInvestorDrafts extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = InvestorDraftResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => InvestorDraftResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => InvestorDraftResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => InvestorDraftResource::canForceDelete($record)),
        ]);
    }
}
