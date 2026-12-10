<?php

namespace App\Filament\Resources\StorefrontProjects\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontProject extends EditRecord
{
    protected static string $resource = StorefrontProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
        ];
    }
}
