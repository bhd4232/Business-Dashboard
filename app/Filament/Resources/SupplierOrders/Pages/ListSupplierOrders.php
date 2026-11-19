<?php

namespace App\Filament\Resources\SupplierOrders\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierOrders\SupplierOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSupplierOrders extends ListRecords
{
    protected static string $resource = SupplierOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SupplierOrderResource::class),
            CreateAction::make(),
        ];
    }
}
