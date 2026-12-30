<?php

namespace App\Filament\Resources\StorefrontCertifications\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontCertification extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontCertificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
