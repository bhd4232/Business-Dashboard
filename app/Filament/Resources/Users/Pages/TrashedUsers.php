<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Users\UserResource;

/**
 * Users moved to Trash (owner request 2026-11-01, docs/delete-and-trash-plan.md T7b-2).
 * A user in Trash cannot sign in; only a user with no records gets here.
 */
class TrashedUsers extends TrashedRecords
{
    protected static string $resource = UserResource::class;
}
