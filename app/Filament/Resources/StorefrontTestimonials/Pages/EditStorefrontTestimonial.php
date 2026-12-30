<?php

namespace App\Filament\Resources\StorefrontTestimonials\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontTestimonial extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontTestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
