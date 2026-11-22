<?php

namespace App\Filament\Resources\ConversationChannels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ConversationChannels\ConversationChannelResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleted chat channels. A channel here receives no webhook and sends nothing, and the conversations and messages it archived stay; Restore turns it back on as it was (owner request 2026-11-01, docs/delete-and-trash-plan.md T4b).
 */
class TrashedConversationChannels extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = ConversationChannelResource::class;

    public function getTitle(): string
    {
        return __('Chat channels trash');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            RestoreAction::make()
                ->button()
                ->color('gray')
                ->authorize(fn (Model $record): bool => ConversationChannelResource::canRestore($record))
                ->using(fn (Model $record, RestoreAction $action): bool => $this->restoreRecord($record, $action)),
            ActionGroup::make([
                ForceDeleteAction::make()
                    ->label(__('Delete permanently'))
                    ->authorize(fn (Model $record): bool => ConversationChannelResource::canForceDelete($record)),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton()
                ->visible(fn (Model $record): bool => ConversationChannelResource::canForceDelete($record)),
        ]);
    }
}
