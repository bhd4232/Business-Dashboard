<?php

namespace App\Filament\Resources\StorefrontProjects\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontProjects extends TrashedRecords
{
    protected static string $resource = StorefrontProjectResource::class;
}
