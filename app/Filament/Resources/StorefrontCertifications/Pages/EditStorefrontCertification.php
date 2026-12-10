<?php

namespace App\Filament\Resources\StorefrontCertifications\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontCertification extends EditRecord
{
    protected static string $resource = StorefrontCertificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
        ];
    }
}
