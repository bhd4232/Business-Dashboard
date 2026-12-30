<?php

namespace App\Filament\Resources\StorefrontProjects\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontProject extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
