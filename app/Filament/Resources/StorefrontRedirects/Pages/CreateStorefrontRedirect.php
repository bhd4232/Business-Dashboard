<?php

namespace App\Filament\Resources\StorefrontRedirects\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontRedirect extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontRedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
