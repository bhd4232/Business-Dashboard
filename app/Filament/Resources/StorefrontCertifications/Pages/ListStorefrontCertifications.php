<?php

namespace App\Filament\Resources\StorefrontCertifications\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontCertifications extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontCertificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontCertificationResource::class),
            CreateAction::make(),
        ];
    }
}
