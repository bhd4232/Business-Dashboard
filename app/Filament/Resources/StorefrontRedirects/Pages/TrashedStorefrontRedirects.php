<?php

namespace App\Filament\Resources\StorefrontRedirects\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontRedirects extends TrashedRecords
{
    protected static string $resource = StorefrontRedirectResource::class;
}
