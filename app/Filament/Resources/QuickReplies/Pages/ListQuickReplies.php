<?php

namespace App\Filament\Resources\QuickReplies\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListQuickReplies extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = QuickReplyResource::class;

    public function getTitle(): string
    {
        return __('Quick Replies');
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
            TrashedRecords::linkAction(QuickReplyResource::class),
            CreateAction::make()
                ->label(__('New quick reply'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
