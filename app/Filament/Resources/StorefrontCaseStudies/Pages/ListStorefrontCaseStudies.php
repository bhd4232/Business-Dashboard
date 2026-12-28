<?php

namespace App\Filament\Resources\StorefrontCaseStudies\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontCaseStudies extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontCaseStudyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontCaseStudyResource::class),
            CreateAction::make(),
        ];
    }
}
