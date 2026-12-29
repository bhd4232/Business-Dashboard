<?php

namespace App\Filament\Resources\DocumentationArticles\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\DocumentationArticles\DocumentationArticleResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted documentation articles (owner request 2026-11-01, docs/delete-and-trash-plan.md T7a).
 */
class TrashedDocumentationArticles extends TrashedRecords
{
    use HasCardListPage;

    protected static string $resource = DocumentationArticleResource::class;
}
