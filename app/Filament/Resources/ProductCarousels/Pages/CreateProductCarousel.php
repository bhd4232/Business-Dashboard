<?php

namespace App\Filament\Resources\ProductCarousels\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\ProductCarousels\ProductCarouselResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProductCarousel extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ProductCarouselResource::class;

    public function getTitle(): string
    {
        return __('New carousel');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
