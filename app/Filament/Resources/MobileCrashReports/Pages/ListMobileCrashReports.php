<?php

namespace App\Filament\Resources\MobileCrashReports\Pages;

use App\Filament\Concerns\HasSettingsPageDesign;
use App\Filament\Resources\MobileCrashReports\MobileCrashReportResource;
use Filament\Resources\Pages\ListRecords;

class ListMobileCrashReports extends ListRecords
{
    use HasSettingsPageDesign;

    protected static string $resource = MobileCrashReportResource::class;
}