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
        // Shown without a minus sign: the wording says which way it goes, as in the Supplier account report.
        $balance = (float) ($account?->balance() ?? 0);

        return [
            'name' => $supplier->name,
            'company' => $supplier->company_name ?: __('No company'),
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'active' => (bool) $supplier->is_active,
            'address' => $supplier->address,
            'opening' => MoneyFormatter::screenCurrency((float) $supplier->opening_balance, 'BDT'),
            'current' => MoneyFormatter::screenCurrency((float) $supplier->current_balance, 'BDT'),
            'purchases' => $supplier->purchases()->count(),
            'hasAccount' => $account !== null,
            'accountBalance' => $account ? MoneyFormatter::screenCurrency(abs($balance), 'BDT') : null,
            'accountNote' => $account === null ? __('No goods received yet') : self::balanceWording($balance),
        ];
    }

    /** Which way the supplier account stands, in the words of the Supplier account report. */
    public static function balanceWording(float $balance): string
    {
        return match (true) {
            $balance > 0 => __('Supplier still gets from us'),
            $balance < 0 => __('We have given more than the goods are worth'),
            default => __('Settled'),
        };
    }
}
