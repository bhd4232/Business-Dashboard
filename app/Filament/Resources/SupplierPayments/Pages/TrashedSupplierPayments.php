<?php

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted supplier payments. Moving one to Trash takes its money off the account and puts the amount back on the supplier's payable; Restore books it again, unless that would make the account balance negative.
 */
class TrashedSupplierPayments extends TrashedRecords
{
    protected static string $resource = SupplierPaymentResource::class;
}
