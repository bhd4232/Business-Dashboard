<?php

namespace App\Filament\Resources\StaffSheets\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StaffSheets\StaffSheetResource;

/** Deleted staff sheets: the owner (or someone who manages users, for a team sheet) restores or removes them for good. */
class TrashedStaffSheets extends TrashedRecords
{
    protected static string $resource = StaffSheetResource::class;
}
