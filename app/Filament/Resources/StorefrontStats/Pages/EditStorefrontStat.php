<?php

namespace App\Filament\Resources\StorefrontStats\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontStat extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontStatResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
