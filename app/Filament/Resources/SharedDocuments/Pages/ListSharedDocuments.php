<?php

namespace App\Filament\Resources\SharedDocuments\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SharedDocuments\SharedDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSharedDocuments extends ListRecords
{
    protected static string $resource = SharedDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SharedDocumentResource::class),
            CreateAction::make()->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
