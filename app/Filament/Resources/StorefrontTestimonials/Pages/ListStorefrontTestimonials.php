<?php

namespace App\Filament\Resources\StorefrontTestimonials\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontTestimonials extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontTestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontTestimonialResource::class),
            CreateAction::make(),
        ];
    }
}
