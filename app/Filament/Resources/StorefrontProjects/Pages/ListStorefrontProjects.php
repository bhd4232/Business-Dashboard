<?php

namespace App\Filament\Resources\StorefrontProjects\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontProjects extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontProjectResource::class),
            CreateAction::make(),
        ];
    }
}
