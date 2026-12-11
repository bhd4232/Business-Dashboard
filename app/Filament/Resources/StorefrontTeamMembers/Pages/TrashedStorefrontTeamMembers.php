<?php

namespace App\Filament\Resources\StorefrontTeamMembers\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;

/**
 * Deleted website content (owner request 2026-11-01, docs/delete-and-trash-plan.md T3).
 */
class TrashedStorefrontTeamMembers extends TrashedRecords
{
    protected static string $resource = StorefrontTeamMemberResource::class;
}
