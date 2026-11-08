<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\Pages\TrashedRecords;

/** Investment projects that were deleted (owner answer 2026-11-07): restore one, or delete it for good. */
class TrashedInvestmentProjects extends TrashedRecords
{
    protected static string $resource = InvestmentProjectResource::class;
}
