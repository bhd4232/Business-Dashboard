<?php

namespace App\Filament\Resources\StorefrontStats\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontStats extends ListRecords
{
    protected static string $resource = StorefrontStatResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontStatResource::class),
            CreateAction::make(),
        ];
    }
}
