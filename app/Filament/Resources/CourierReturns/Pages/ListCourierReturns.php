<?php

namespace App\Filament\Resources\CourierReturns\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\CourierReturns\CourierReturnResource;
use Filament\Resources\Pages\ListRecords;

class ListCourierReturns extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = CourierReturnResource::class;
}
