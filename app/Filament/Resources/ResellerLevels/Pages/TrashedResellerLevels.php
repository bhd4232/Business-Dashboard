<?php

namespace App\Filament\Resources\ResellerLevels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\ResellerLevels\ResellerLevelResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted reseller levels. While a level is here, the resellers who had it use the company amounts; Restore makes the level apply to them again (owner request 2026-11-01, docs/delete-and-trash-plan.md T4b).
 */
class TrashedResellerLevels extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerLevelResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => ResellerLevelResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => ResellerLevelResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => ResellerLevelResource::canForceDelete($record)),
        ]);
    }
}
