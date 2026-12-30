<?php

namespace App\Filament\Resources\DocumentationArticles\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\DocumentationArticles\DocumentationArticleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDocumentationArticle extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = DocumentationArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
