<?php

namespace App\Filament\Resources\StorefrontCaseStudies\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontCaseStudies extends TrashedRecords
{
    protected static string $resource = StorefrontCaseStudyResource::class;
}
