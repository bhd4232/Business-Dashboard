<?php

namespace App\Filament\Resources\EmailLogs\Pages;

use App\Filament\Concerns\HasSettingsPageDesign;
use App\Filament\Resources\EmailLogs\EmailLogResource;
use Filament\Resources\Pages\ListRecords;

class ListEmailLogs extends ListRecords
{
    use HasSettingsPageDesign;

    protected static string $resource = EmailLogResource::class;

    public function getSubheading(): ?string
    {
        return EmailLogResource::logNotice();
    }
}