<?php

namespace App\Filament\Resources\StorefrontTestimonials\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontTestimonials extends TrashedRecords
{
    protected static string $resource = StorefrontTestimonialResource::class;
}
