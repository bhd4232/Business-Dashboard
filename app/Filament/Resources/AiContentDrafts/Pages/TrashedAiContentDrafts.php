<?php

namespace App\Filament\Resources\AiContentDrafts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\AiContentDrafts\AiContentDraftResource;
use App\Filament\Resources\Pages\TrashedRecords;

class TrashedAiContentDrafts extends TrashedRecords
{
    use HasListPageDesign;

    protected static string $resource = AiContentDraftResource::class;

    public function getTitle(): string
    {
        return __('Drafts trash');
    }
}
