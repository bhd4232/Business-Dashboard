<?php

namespace App\Filament\Resources\FormLeads\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted unfinished forms. A row here is not reopened by the website (the same browser tab sends into it in vain) and
 * is still removed after 90 days when it was never converted.
 */
class TrashedFormLeads extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = FormLeadResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => FormLeadResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => FormLeadResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => FormLeadResource::canForceDelete($record)),
        ]);
    }
}
