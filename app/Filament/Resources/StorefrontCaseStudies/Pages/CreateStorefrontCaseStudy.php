<?php

namespace App\Filament\Resources\StorefrontCaseStudies\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontCaseStudy extends CreateRecord
{
    protected static string $resource = StorefrontCaseStudyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
        ];
    }
}
