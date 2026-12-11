<?php

namespace App\Filament\Resources\StorefrontRedirects\Pages;

use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontRedirect extends EditRecord
{
    protected static string $resource = StorefrontRedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
