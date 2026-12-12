<?php

namespace App\Filament\Resources\StorefrontCaseStudies\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontCaseStudy extends EditRecord
{
    protected static string $resource = StorefrontCaseStudyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
        ];
    }
}
