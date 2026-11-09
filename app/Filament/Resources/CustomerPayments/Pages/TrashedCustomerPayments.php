<?php

namespace App\Filament\Resources\CustomerPayments\Pages;

use App\Filament\Resources\CustomerPayments\CustomerPaymentResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted customer payments. Moving one to Trash takes its money off the account and puts the amount back on the customer's due; Restore books it again.
 */
class TrashedCustomerPayments extends TrashedRecords
{
    protected static string $resource = CustomerPaymentResource::class;
}
