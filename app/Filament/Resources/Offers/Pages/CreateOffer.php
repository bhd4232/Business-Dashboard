<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\Offers\OfferResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOffer extends CreateRecord
{
    protected static string $resource = OfferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
        ];
    }
}
