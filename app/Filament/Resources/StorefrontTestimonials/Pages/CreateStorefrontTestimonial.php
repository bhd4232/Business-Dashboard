<?php

namespace App\Filament\Resources\StorefrontTestimonials\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontTestimonial extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontTestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
