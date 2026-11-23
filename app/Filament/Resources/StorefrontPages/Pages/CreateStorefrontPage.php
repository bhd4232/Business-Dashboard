<?php

namespace App\Filament\Resources\StorefrontPages\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontPages\StorefrontPageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontPage extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontPageResource::class;

    public function getTitle(): string
    {
        return __('New page');
    }

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
