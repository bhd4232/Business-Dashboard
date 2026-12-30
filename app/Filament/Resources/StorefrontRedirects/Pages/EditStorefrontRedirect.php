<?php

namespace App\Filament\Resources\StorefrontRedirects\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontRedirect extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontRedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
