<?php

namespace App\Filament\Ims\Office\Resources\ProjectUpdates\Pages;

use App\Filament\Ims\Office\Resources\ProjectUpdates\ProjectUpdateResource;
use App\Filament\Resources\Pages\TrashedRecords;

/** Project updates that were deleted (owner 2026-12-17): restore one, or delete it for good. */
class TrashedProjectUpdates extends TrashedRecords
{
    protected static string $resource = ProjectUpdateResource::class;
}
