<?php

namespace App\Filament\Resources\StorefrontPartners\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontPartners\StorefrontPartnerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontPartner extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
