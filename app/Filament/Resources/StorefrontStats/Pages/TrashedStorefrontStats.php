<?php

namespace App\Filament\Resources\StorefrontStats\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontStats extends TrashedRecords
{
    protected static string $resource = StorefrontStatResource::class;
}
