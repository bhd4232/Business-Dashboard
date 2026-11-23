<?php

namespace App\Filament\Resources\StorefrontPages\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontPages\StorefrontPageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontPage extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
        ];
    }
}
