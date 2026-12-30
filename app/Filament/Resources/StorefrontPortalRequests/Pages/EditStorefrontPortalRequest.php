<?php

namespace App\Filament\Resources\StorefrontPortalRequests\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontPortalRequest extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontPortalRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
