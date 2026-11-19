<?php

namespace App\Filament\Resources\StorefrontSlides\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSlides\StorefrontSlideResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontSlide extends CreateRecord
{
    protected static string $resource = StorefrontSlideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
        ];
    }
}
