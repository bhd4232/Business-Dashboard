<?php

namespace App\Filament\Resources\SupplierAccountAdjustments\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;

/**
 * Deleted supplier account entries. An entry in Trash is out of the supplier's account; Restore puts it back. Owner request 2026-11-01, docs/delete-and-trash-plan.md T9.
 */
class TrashedSupplierAccountAdjustments extends TrashedRecords
{
    protected static string $resource = SupplierAccountAdjustmentResource::class;
}
