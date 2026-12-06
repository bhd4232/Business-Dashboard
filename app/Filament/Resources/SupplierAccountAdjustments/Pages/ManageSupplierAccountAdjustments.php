<?php

namespace App\Filament\Resources\SupplierAccountAdjustments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplierAccountAdjustments extends ManageRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierAccountAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SupplierAccountAdjustmentResource::class),
            CreateAction::make(),
        ];
    }
}
