<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderPayment;

/**
 * Sets the "Advance / paid amount" of an existing order to what staff typed on the edit page (owner request 2026-11-05).
 *
 * An order's paid amount is always the sum of its Payments History rows (the ledger that also posts into the money
 * accounts), so a typed total is never written to the order directly. The gap is closed in the ledger instead: a
 * higher amount adds a payment row (into the chosen account), a lower amount takes the difference off the newest
 * payments first — a row that would reach 0 is removed. The rows' own hooks then repost the accounts and recompute the
 * order's paid and due amounts.
 */
class OrderPaidAmountService
{
    /**
     * @return float the change applied: positive when money was added, negative when it was taken off, 0 when nothing changed
     */
    public function set(Order $order, float $target, ?int $accountId = null): float
    {
        $target = round(max($target, 0), 2);
        $current = round((float) $order->payments()->sum('amount'), 2);
        $difference = round($target - $current, 2);

        if ($difference === 0.0) {
            return 0.0;
        }

        if ($difference > 0) {
            $order->payments()->create([
                'company_id' => $order->company_id,
                'type' => $current > 0 ? OrderPayment::TYPE_PARTIAL : OrderPayment::TYPE_ADVANCE,
                'method' => 'cash',
                'account_id' => $accountId,
                'amount' => $difference,
                'note' => 'Added from the order edit page.',
                'paid_at' => now()->toDateString(),
            ]);

            return $difference;
        }

        $remaining = -$difference;

        $order->payments()->orderByDesc('paid_at')->orderByDesc('id')->get()->each(function (OrderPayment $payment) use (&$remaining): void {
            if ($remaining <= 0) {
                return;
            }

            $amount = (float) $payment->amount;

            if ($amount <= $remaining) {
                $remaining = round($remaining - $amount, 2);
                $payment->delete();

                return;
            }

            $payment->update([
                'amount' => round($amount - $remaining, 2),
                'note' => trim(($payment->note ? $payment->note.' ' : '').'Lowered from the order edit page.'),
            ]);
            $remaining = 0;
        });

        return $difference;
    }
}
