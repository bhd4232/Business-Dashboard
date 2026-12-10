<?php

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted knowledge-base documents (owner request 2026-11-01, docs/delete-and-trash-plan.md T7a).
 */
class TrashedKnowledgeDocuments extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = KnowledgeDocumentResource::class;

    public function getTitle(): string
    {
        return __('Knowledge documents trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => KnowledgeDocumentResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => KnowledgeDocumentResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => KnowledgeDocumentResource::canForceDelete($record)),
        ]);
    }
}
