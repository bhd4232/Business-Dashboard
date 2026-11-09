<?php

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted knowledge-base documents (owner request 2026-11-01, docs/delete-and-trash-plan.md T7a).
 */
class TrashedKnowledgeDocuments extends TrashedRecords
{
    protected static string $resource = KnowledgeDocumentResource::class;
}
