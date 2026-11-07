<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Accounts nothing relies on, moved to Trash (owner rule 2026-11-06: an account with transactions, vouchers or an opening balance is never deleted).
 */
class TrashedAccounts extends TrashedRecords
{
    protected static string $resource = AccountResource::class;
}
