<?php

namespace App\Filament\Resources\UserRoles\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\UserRoles\UserRoleResource;

/**
 * Deleted user roles (owner request 2026-11-01, docs/delete-and-trash-plan.md T7b).
 */
class TrashedUserRoles extends TrashedRecords
{
    protected static string $resource = UserRoleResource::class;
}
