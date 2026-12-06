<?php

namespace App\Filament\Resources\StorefrontCertifications\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontCertifications extends TrashedRecords
{
    protected static string $resource = StorefrontCertificationResource::class;
}
