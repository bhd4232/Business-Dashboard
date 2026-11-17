<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Investment projects that were deleted (owner answer 2026-11-07): restore one, or delete it for good. */
class TrashedInvestmentProjects extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = InvestmentProjectResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => InvestmentProjectResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => InvestmentProjectResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => InvestmentProjectResource::canForceDelete($record)),
        ]);
    }
}
