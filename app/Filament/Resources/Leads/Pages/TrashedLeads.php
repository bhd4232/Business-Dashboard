<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted leads. A lead here gets no broadcast and no follow-up reminder and is not on the Needs attention list; its activities and quotations stay, and Restore brings it back as it was (owner request 2026-11-01, docs/delete-and-trash-plan.md T4b).
 */
class TrashedLeads extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = LeadResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => LeadResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => LeadResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => LeadResource::canForceDelete($record)),
        ]);
    }
}
