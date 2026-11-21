<?php

namespace App\Filament\Resources\InvestmentRecords\Pages;

use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
use Filament\Resources\Pages\ViewRecord;

class ViewInvestmentRecord extends ViewRecord
{
    protected static string $resource = InvestmentRecordResource::class;

    public function getTitle(): string
    {
        return __('Investment record');
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-investment-record-page'];
    }

    protected function getHeaderActions(): array
    {
        return [InvestmentRecordResource::withdrawAction()];
    }
}
