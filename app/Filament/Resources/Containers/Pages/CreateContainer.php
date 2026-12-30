<?php

namespace App\Filament\Resources\Containers\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Containers\ContainerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContainer extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ContainerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
