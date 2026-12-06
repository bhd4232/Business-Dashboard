<?php

namespace App\Filament\Resources\StorefrontBlogPosts\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontBlogPosts extends TrashedRecords
{
    protected static string $resource = StorefrontBlogPostResource::class;
}
