<?php

namespace App\Filament\Resources\CompanyFaqs\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\CompanyFaqs\CompanyFaqResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCompanyFaq extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = CompanyFaqResource::class;

    public function getTitle(): string
    {
        return __('New FAQ');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
