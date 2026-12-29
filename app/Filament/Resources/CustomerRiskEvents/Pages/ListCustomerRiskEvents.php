<?php

namespace App\Filament\Resources\CustomerRiskEvents\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\CustomerRiskEvents\CustomerRiskEventResource;
use Filament\Resources\Pages\ListRecords;

class ListCustomerRiskEvents extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = CustomerRiskEventResource::class;
}
