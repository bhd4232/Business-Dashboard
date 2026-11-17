<?php

namespace App\Filament\Resources\StorefrontComplaints\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontComplaints\StorefrontComplaintResource;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontComplaint extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontComplaintResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
