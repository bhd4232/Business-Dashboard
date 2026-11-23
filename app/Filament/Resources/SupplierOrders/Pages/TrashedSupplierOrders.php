<?php

namespace App\Filament\Resources\SupplierOrders\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierOrders\SupplierOrderResource;

/**
 * Deleted supplier orders. While an order is here its pieces are back in stock and it is out of the supplier's account; Restore takes the pieces out again (and says so when the stock is no longer enough). Owner request 2026-11-01, docs/delete-and-trash-plan.md T9.
 */
class TrashedSupplierOrders extends TrashedRecords
{
    protected static string $resource = SupplierOrderResource::class;
}
