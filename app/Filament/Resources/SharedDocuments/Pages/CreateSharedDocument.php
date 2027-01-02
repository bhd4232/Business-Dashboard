<?php

namespace App\Filament\Resources\SharedDocuments\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\SharedDocuments\SharedDocumentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSharedDocument extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = SharedDocumentResource::class;

    protected static bool $canCreateAnother = false;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'uploaded_by' => auth()->id()];
    }
}
