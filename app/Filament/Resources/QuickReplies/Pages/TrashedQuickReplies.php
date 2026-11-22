<?php

namespace App\Filament\Resources\QuickReplies\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted quick replies (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedQuickReplies extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = QuickReplyResource::class;

    public function getTitle(): string
    {
        return __('Quick replies trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => QuickReplyResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => QuickReplyResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => QuickReplyResource::canForceDelete($record)),
        ]);
    }
}
