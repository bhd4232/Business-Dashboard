<?php

namespace App\Filament\Resources\StorefrontFaqs\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontFaqs extends TrashedRecords
{
    protected static string $resource = StorefrontFaqResource::class;
}
