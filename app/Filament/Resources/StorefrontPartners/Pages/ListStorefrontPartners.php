<?php

namespace App\Filament\Resources\StorefrontPartners\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontPartners\StorefrontPartnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontPartners extends ListRecords
{
    protected static string $resource = StorefrontPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontPartnerResource::class),
            CreateAction::make(),
        ];
    }
}
