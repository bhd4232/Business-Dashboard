<?php

namespace App\Filament\Resources\StorefrontPortalRequests\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontPortalRequests extends TrashedRecords
{
    protected static string $resource = StorefrontPortalRequestResource::class;
}
