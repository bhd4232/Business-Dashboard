<?php

namespace App\Observers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\OrderPayment;
use App\Services\BusinessNotificationService;
use Throwable;

/**
 * Tells the staff when money arrives by itself: a website customer's online advance or full payment, or a
 * reseller's online advance (owner request 2026-12-16). A payment a staff member types in is not announced,
 * they just did it (`received_by` is only set for a signed-in staff user).
 */
class OrderPaymentNotificationObserver
{
    public function __construct(protected BusinessNotificationService $notifications) {}

    public function created(OrderPayment $payment): void
    {
        if ($payment->received_by !== null) {
            return;
        }

        try {
            $order = $payment->order()->withoutGlobalScopes()->with('company')->first();

            if ($order === null || $order->company === null || $order->isHistoricalImport()) {
                return;
            }

            $number = filled($order->order_number) ? "#{$order->order_number}" : "#{$order->getKey()}";
            $customer = filled($order->customer_name) ? " ({$order->customer_name})" : '';
            $amount = rtrim(rtrim(number_format((float) $payment->amount, 2, '.', ''), '0'), '.');
            // The order's own due is refreshed just after this event, so it is worked out here from the ledger.
            $due = rtrim(rtrim(number_format(max((float) $order->total_amount - (float) $order->payments()->sum('amount'), 0), 2, '.', ''), '0'), '.');

            $this->notifications->notifyCompany(
                $order->company,
                'order.payment_received',
                'notifications.orders',
                'Payment received',
                "Tk {$amount} received for order {$number}{$customer}. Still due: Tk {$due}.",
                actionUrl: OrderResource::getUrl('view', ['record' => $order], panel: 'admin'),
                actionLabel: 'View order',
            );
        } catch (Throwable $exception) {
            // A payment is never undone because the alert could not be sent.
            report($exception);
        }
    }
}
