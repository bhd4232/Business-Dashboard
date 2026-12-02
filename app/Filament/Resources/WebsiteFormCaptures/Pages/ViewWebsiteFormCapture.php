<?php

namespace App\Filament\Resources\WebsiteFormCaptures\Pages;

use App\Filament\Resources\WebsiteFormCaptures\Actions\FormCaptureActions;
use App\Filament\Resources\WebsiteFormCaptures\WebsiteFormCaptureResource;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;

class ViewWebsiteFormCapture extends ViewRecord
{
    protected static string $resource = WebsiteFormCaptureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FormCaptureActions::createLead(),
            ActionGroup::make([
                FormCaptureActions::markContacted(),
                FormCaptureActions::dismiss(),
                FormCaptureActions::markSpam(),
            ]),
        ];
    }
}
