<?php

namespace App\Filament\Resources\SharedDocuments\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\SharedDocuments\SharedDocumentResource;
use App\Support\ListHeaderActions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSharedDocument extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = SharedDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SharedDocumentResource::printAction(),
            ListHeaderActions::menu([
                DeleteAction::make(),
            ]),
            $this->getStickySaveFormAction(),
        ];
    }
}
