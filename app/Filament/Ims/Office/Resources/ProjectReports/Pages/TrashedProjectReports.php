<?php

namespace App\Filament\Ims\Office\Resources\ProjectReports\Pages;

use App\Filament\Ims\Office\Resources\ProjectReports\ProjectReportResource;
use App\Filament\Resources\Pages\TrashedRecords;

/** Draft project reports that were deleted (owner answer 2026-11-07): restore one, or delete it for good. A published report is never deleted. */
class TrashedProjectReports extends TrashedRecords
{
    protected static string $resource = ProjectReportResource::class;
}
