<?php

namespace App\Filament\Resources\StorefrontFaqs\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontFaq extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
