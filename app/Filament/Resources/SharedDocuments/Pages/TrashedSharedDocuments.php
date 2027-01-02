<?php

namespace App\Filament\Resources\SharedDocuments\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SharedDocuments\SharedDocumentResource;

class TrashedSharedDocuments extends TrashedRecords
{
    protected static string $resource = SharedDocumentResource::class;
}
