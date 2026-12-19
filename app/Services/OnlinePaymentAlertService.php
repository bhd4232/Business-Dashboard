<?php

namespace App\Services;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\OrderPayment;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells the staff that money arrived online for an order (owner request 2026-12-16): a website customer's advance or
 * full payment through the gateway, or a reseller's online advance.
 *
 * Only the places where online money is actually entered call it (StorefrontOrderPlacementService::placePaidCheckout,
 * ResellerOwnCourierService::recordOnlinePayment). A row that is only bookkeeping (a reseller's deposit or earnings
 * used for an order, an import, staff typing a payment) is never announced as money received.
 */
class OnlinePaymentAlertService
{
    public function __construct(protected BusinessNotificationService $notifications) {}

    /**
     * Sends the alert once the surrounding database transaction is committed (at once when there is none), so a
     * payment or order that is rolled back never announces money, and the order's due amount is final when read.
     */
    public function afterCommit(OrderPayment $payment): void
    {
        $paymentId = (int) $payment->getKey();

        DB::afterCommit(function () use ($paymentId): void {
            $this->send($paymentId);
        });
    }

    public function send(int $paymentId): void
    {
        try {
            $payment = OrderPayment::withoutGlobalScopes()->find($paymentId);
            $order = $payment ? Order::withoutGlobalScopes()->with('company')->find($payment->order_id) : null;

            if ($order === null || $order->company === null || $order->isHistoricalImport()) {
                return;
            }

            $number = filled($order->order_number) ? (string) $order->order_number : (string) $order->getKey();
            $customer = filled($order->customer_name) ? ' ('.$order->customer_name.')' : '';

            $this->notifications->notifyCompany(
                $order->company,
                'order.payment_received',
                'notifications.orders',
                __('Payment received online'),
                __('Tk :amount received online for order :order:customer. Still due: Tk :due.', [
                    'amount' => self::money($payment->amount),
                    'order' => $number,
                    'customer' => $customer,
                    'due' => self::money($order->due_amount),
                ]),
                actionUrl: OrderResource::getUrl('view', ['record' => $order], panel: 'admin'),
                actionLabel: __('View order'),
            );
        } catch (Throwable $exception) {
            // The money is already entered; an alert that cannot be sent never undoes it, but it is reported.
            report($exception);
        }
    }

    protected static function money(mixed $amount): string
    {
        return rtrim(rtrim(number_format((float) $amount, 2, '.', ''), '0'), '.');
    }
}
