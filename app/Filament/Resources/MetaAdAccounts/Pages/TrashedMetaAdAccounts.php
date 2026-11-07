<?php

namespace App\Filament\Resources\MetaAdAccounts\Pages;

use App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted Meta ad accounts (owner request 2026-11-01, docs/delete-and-trash-plan.md T7a).
 */
class TrashedMetaAdAccounts extends TrashedRecords
{
    protected static string $resource = MetaAdAccountResource::class;
}
