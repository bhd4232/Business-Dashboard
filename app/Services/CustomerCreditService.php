<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCreditEntry;
use App\Models\Order;
use App\Models\OrderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A customer's credit (owner request 2026-12-17): "someone orders ৳54,000 and pays ৳1,00,000; after the invoice the
 * ৳46,000 left must stay as their credit."
 *
 * - Money paid on an order above its total becomes credit. It is worked out from the order's Payments History every
 *   time the payments or the order's total change, so editing or removing a payment moves the credit with it.
 * - Credit pays another order only when staff choose to ("Pay from customer credit"): a Payments History row with the
 *   method "Customer credit" (no money account: the money already came in with the first order) and a minus row here.
 * - The customer's balance counts it: credit lowers what they owe, and a balance below zero is credit.
 *
 * A reseller's order is left out: its extra money goes to the reseller's own deposit (ResellerOwnCourierService).
 * An order with no customer cannot hold credit; its extra payment is reported by the order's figures only.
 */
class CustomerCreditService
{
    /** The customer's credit now: everything paid above order totals, minus what already paid other orders. */
    public function balance(Customer|int|null $customer): float
    {
        $customerId = $customer instanceof Customer ? $customer->getKey() : $customer;

        if (! $customerId) {
            return 0.0;
        }

        return round((float) CustomerCreditEntry::withoutGlobalScopes()->where('customer_id', $customerId)->sum('amount'), 2);
    }

    /** Keeps the order's "paid above the total" credit equal to its Payments History. Safe to call any number of times. */
    public function syncOverpayment(Order $order): void
    {
        if (! $order->exists) {
            return;
        }

        $existing = CustomerCreditEntry::withoutGlobalScopes()
            ->where('order_id', $order->getKey())
            ->where('type', CustomerCreditEntry::TYPE_OVERPAYMENT)
            ->get();

        $paid = round((float) $order->payments()->sum('amount'), 2);
        $extra = round($paid - (float) $order->total_amount, 2);
        $eligible = $order->customer_id && ! $order->reseller_customer_id && ! $order->trashed();

        if (! $eligible || $extra <= 0) {
            $existing->each->delete();

            return;
        }

        $row = $existing->shift();
        $existing->each->delete();
        $note = 'Paid Tk '.self::money($paid).' on order '.($order->order_number ?: '#'.$order->getKey())
            .' of Tk '.self::money($order->total_amount).'.';

        if ($row === null) {
            CustomerCreditEntry::query()->withoutGlobalScopes()->create([
                'company_id' => $order->company_id,
                'customer_id' => $order->customer_id,
                'order_id' => $order->getKey(),
                'type' => CustomerCreditEntry::TYPE_OVERPAYMENT,
                'amount' => $extra,
                'note' => $note,
            ]);

            return;
        }

        if (round((float) $row->amount, 2) !== $extra || (int) $row->customer_id !== (int) $order->customer_id || $row->note !== $note) {
            $row->forceFill(['amount' => $extra, 'customer_id' => $order->customer_id, 'note' => $note])->save();
        }
    }

    /** The most credit can pay on this order now (0 when it cannot be used here). */
    public function usableOn(Order $order): float
    {
        if (! $order->customer_id || $order->reseller_customer_id) {
            return 0.0;
        }

        $due = round(max((float) $order->total_amount - (float) $order->payments()->sum('amount'), 0), 2);

        return round(max(min($this->balance($order->customer_id), $due), 0), 2);
    }

    /**
     * Pays the order from the customer's credit: a Payments History row (method "Customer credit", no money account)
     * and a minus row in the credit. $amount defaults to all that can be used.
     */
    public function useOnOrder(Order $order, ?float $amount = null): OrderPayment
    {
        return DB::transaction(function () use ($order, $amount): OrderPayment {
            // One customer's credit is used by one order at a time.
            Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->customer_id);
            $order = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->getKey());
            $usable = $this->usableOn($order);
            $amount = round($amount ?? $usable, 2);

            if ($amount <= 0 || $amount > $usable) {
                throw ValidationException::withMessages([
                    'amount' => __('The customer credit can pay at most :amount on this order.', ['amount' => number_format($usable, 2)]),
                ]);
            }

            // Saving the row writes the minus credit row (OrderPayment hooks -> syncUse()).
            return OrderPayment::query()->create([
                'company_id' => $order->company_id,
                'order_id' => $order->getKey(),
                'type' => $amount >= round((float) $order->due_amount, 2) ? OrderPayment::TYPE_FINAL : OrderPayment::TYPE_PARTIAL,
                'method' => OrderPayment::METHOD_CUSTOMER_CREDIT,
                'amount' => $amount,
                'note' => 'Paid from the customer\'s credit.',
            ]);
        });
    }

    /**
     * Keeps the minus credit row of a "Customer credit" payment equal to it: removed with the payment (also to Trash),
     * back when the payment is restored.
     */
    public function syncUse(OrderPayment $payment): void
    {
        $existing = CustomerCreditEntry::withoutGlobalScopes()->where('order_payment_id', $payment->getKey())->get();
        $order = $payment->order()->withoutGlobalScopes()->first();

        if ($payment->method !== OrderPayment::METHOD_CUSTOMER_CREDIT || $payment->trashed() || ! $order?->customer_id) {
            $existing->each->delete();

            return;
        }

        $row = $existing->shift();
        $existing->each->delete();
        $attributes = [
            'company_id' => $payment->company_id,
            'customer_id' => $order->customer_id,
            'order_id' => $order->getKey(),
            'order_payment_id' => $payment->getKey(),
            'type' => CustomerCreditEntry::TYPE_USED,
            'amount' => -round((float) $payment->amount, 2),
            'note' => 'Used on order '.($order->order_number ?: '#'.$order->getKey()).'.',
        ];

        $row === null
            ? CustomerCreditEntry::query()->withoutGlobalScopes()->create($attributes)
            : $row->forceFill($attributes)->save();
    }

    protected static function money(mixed $amount): string
    {
        return rtrim(rtrim(number_format((float) $amount, 2, '.', ''), '0'), '.');
    }
}
