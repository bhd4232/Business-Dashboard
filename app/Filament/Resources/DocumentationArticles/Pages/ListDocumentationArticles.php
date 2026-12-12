<?php

namespace App\Filament\Resources\DocumentationArticles\Pages;

use App\Filament\Concerns\HasSettingsPageDesign;
use App\Filament\Resources\DocumentationArticles\DocumentationArticleResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDocumentationArticles extends ListRecords
{
    use HasSettingsPageDesign;

    protected static string $resource = DocumentationArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(DocumentationArticleResource::class),
            CreateAction::make(),
        ];
    }
}