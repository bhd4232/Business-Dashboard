<?php

namespace App\Filament\Resources\Warehouses\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Warehouses\WarehouseResource;

class TrashedWarehouses extends TrashedRecords
{
    protected static string $resource = WarehouseResource::class;
}
