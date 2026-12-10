<?php

namespace App\Filament\Resources\InvestorGroups\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInvestorGroup extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = InvestorGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }
}
