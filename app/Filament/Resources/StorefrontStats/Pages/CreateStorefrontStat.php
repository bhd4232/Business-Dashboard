<?php

namespace App\Filament\Resources\StorefrontStats\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontStat extends CreateRecord
{
    protected static string $resource = StorefrontStatResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
        ];
    }
}
