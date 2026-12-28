<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\ResellerPayoutRequest;
use App\Models\Voucher;

/**
 * The expenses that are only the payment of a reseller's profit: a withdrawal's voucher books one when it is approved.
 *
 * That profit is already a cost of the order that earned it (the "reseller commission" of the sales figures), so a
 * report that works out the company's profit leaves these expenses out, or the same money is taken off twice. The
 * accounts and the ledger keep them: the money really left the account.
 */
final class ResellerPayoutExpenses
{
    /** @return array<int, true> expense id => true, for the company (or companies) being looked at */
    public static function ids(): array
    {
        // A voucher in Trash still made its expense.
        return Voucher::query()->withTrashed()
            ->where('resulting_model_type', Expense::class)
            ->whereIn('id', ResellerPayoutRequest::query()->whereNotNull('voucher_id')->select('voucher_id'))
            ->pluck('resulting_model_id')
            ->mapWithKeys(fn ($id): array => [(int) $id => true])
            ->all();
    }
}
