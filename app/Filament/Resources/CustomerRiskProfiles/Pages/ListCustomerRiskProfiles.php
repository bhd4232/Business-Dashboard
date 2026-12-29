<?php

namespace App\Filament\Resources\CustomerRiskProfiles\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\CustomerRiskProfiles\CustomerRiskProfileResource;
use App\Filament\Widgets\CustomerRiskOverview;
use Filament\Resources\Pages\ListRecords;

class ListCustomerRiskProfiles extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = CustomerRiskProfileResource::class;

    protected function getHeaderWidgets(): array
    {
        return [CustomerRiskOverview::class];
    }
}
