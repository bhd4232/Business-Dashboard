<?php

namespace App\Filament\Resources\Suppliers\Support;

use App\Models\Supplier;
use App\Support\MoneyFormatter;

class SupplierViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Supplier $supplier): array
    {
        $account = $supplier->hasConsignmentAccount() ? $supplier->accountStatement() : null;

        return [
            'name' => $supplier->name,
            'company' => $supplier->company_name ?: __('No company'),
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'active' => (bool) $supplier->is_active,
            'address' => $supplier->address,
            'opening' => MoneyFormatter::currency((float) $supplier->opening_balance, 'BDT'),
            'current' => MoneyFormatter::currency((float) $supplier->current_balance, 'BDT'),
            'purchases' => $supplier->purchases()->count(),
            'hasAccount' => $account !== null,
            'accountBalance' => $account ? MoneyFormatter::currency($account->balance(), 'BDT') : null,
        ];
    }
}
