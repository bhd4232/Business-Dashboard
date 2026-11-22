<?php

namespace App\Filament\Resources\ConversationChannels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ConversationChannels\ConversationChannelResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListConversationChannels extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ConversationChannelResource::class;

    public function getTitle(): string
    {
        return __('Chat Channels');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(ConversationChannelResource::class),
            CreateAction::make()
                ->label(__('New chat channel'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
