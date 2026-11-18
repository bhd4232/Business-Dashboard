<?php

namespace App\Filament\Resources\SupplierAccountAdjustments\Pages;

use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplierAccountAdjustments extends ManageRecords
{
    protected static string $resource = SupplierAccountAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SupplierAccountAdjustmentResource::class),
        ];
    }
}
