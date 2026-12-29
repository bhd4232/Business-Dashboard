<?php

namespace App\Filament\Resources\StorefrontRedirects\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontRedirects extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontRedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontRedirectResource::class),
            CreateAction::make(),
        ];
    }
}
