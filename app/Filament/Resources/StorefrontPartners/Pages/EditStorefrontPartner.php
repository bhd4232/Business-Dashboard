<?php

namespace App\Filament\Resources\StorefrontPartners\Pages;

use App\Filament\Resources\StorefrontPartners\StorefrontPartnerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontPartner extends EditRecord
{
    protected static string $resource = StorefrontPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
