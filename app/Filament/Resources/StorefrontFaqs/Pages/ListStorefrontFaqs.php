<?php

namespace App\Filament\Resources\StorefrontFaqs\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontFaqs extends ListRecords
{
    protected static string $resource = StorefrontFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontFaqResource::class),
            CreateAction::make(),
        ];
    }
}
