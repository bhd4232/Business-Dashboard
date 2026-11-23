<?php

namespace App\Filament\Resources\StorefrontSlides\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSlides\StorefrontSlideResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontSlide extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontSlideResource::class;

    public function getTitle(): string
    {
        return __('New hero slide');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            BanglaCompanion::translateAllAction(),
        ];
    }
}
