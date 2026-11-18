<?php

namespace App\Filament\Resources\PurchaseReceipts\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\PurchaseReceipts\PurchaseReceiptResource;

/**
 * Deleted goods receipts. While a receipt is here its pieces are out of stock and it is out of the supplier's account; Restore books the stock of every line again. Owner request 2026-11-01, docs/delete-and-trash-plan.md T9.
 */
class TrashedPurchaseReceipts extends TrashedRecords
{
    protected static string $resource = PurchaseReceiptResource::class;
}
