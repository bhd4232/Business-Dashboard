<?php

namespace App\Filament\Resources\AgreementTemplates\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAgreementTemplate extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = AgreementTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'created_by' => auth()->id()];
    }
}
