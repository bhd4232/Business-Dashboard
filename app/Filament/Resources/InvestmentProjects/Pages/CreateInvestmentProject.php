<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInvestmentProject extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = InvestmentProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
