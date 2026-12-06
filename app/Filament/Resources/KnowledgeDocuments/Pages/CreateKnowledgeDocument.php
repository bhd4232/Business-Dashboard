<?php

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateKnowledgeDocument extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = KnowledgeDocumentResource::class;

    public function getTitle(): string
    {
        return __('New knowledge document');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
