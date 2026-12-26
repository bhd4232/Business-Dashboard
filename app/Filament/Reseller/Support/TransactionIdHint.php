<?php

namespace App\Filament\Reseller\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Services\PaymentTransactionCheckService;
use Filament\Forms\Components\TextInput;

/**
 * The "Transaction ID" box of the reseller portal tells the reseller, while they type, that the ID is already on
 * another order of theirs (owner request 2026-12-25). Only a warning: one payment may really cover two orders, and
 * the store checks the money.
 */
final class TransactionIdHint
{
    /** @param  Order|null  $order  the order being paid, which is allowed to carry the ID already */
    public static function on(TextInput $field, Customer $reseller, ?Order $order = null): TextInput
    {
        return $field
            ->live(onBlur: true)
            // info-tip:keep (live value: the reseller's other order with the transaction ID just typed)
            ->helperText(fn (?string $state): ?string => ($used = app(PaymentTransactionCheckService::class)->resellerOrderUsing($reseller, $state, $order)) === null
                ? null
                : __('You already used this transaction ID on order :number. If this is a new payment, type its own ID.', ['number' => $used->order_number]));
    }
}
