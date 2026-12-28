<?php

namespace App\Filament\Resources\StorefrontPortalRequests\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontPortalRequests extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontPortalRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontPortalRequestResource::class),
        ];
    }
}
