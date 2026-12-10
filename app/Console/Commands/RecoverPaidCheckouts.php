<?php

namespace App\Console\Commands;

use App\Models\StorefrontPayment;
use App\Services\StorefrontPaymentService;
use App\Support\PaymentGatewayCheckFailed;
use Illuminate\Console\Command;
use Throwable;

/**
 * Owner report 2026-12-10: a customer paid the advance on a reseller's store, the money was taken, and no order, no
 * thank-you page and no message followed. An order is made only when the customer's browser comes back from the
 * payment page (or the gateway calls back); when neither happened, or the order could not be saved, the payment
 * stayed alone. This asks the gateway about every such payment again and, where the money is there, places the
 * order -- which sends the usual messages. Safe to run any number of times: a payment that has an order is never
 * touched, and one order is made per payment.
 */
class RecoverPaidCheckouts extends Command
{
    protected $signature = 'storefront:recover-paid-checkouts
        {--hours=48 : How far back to look}
        {--limit=50 : At most this many payments per run}';

    protected $description = 'Place the order of every checkout payment that has no order yet, when the gateway confirms the money.';

    public function handle(): int
    {
        $placed = 0;
        $waiting = 0;
        $failed = 0;
        $unreachable = 0;

        $candidates = StorefrontPayment::withoutGlobalScopes()
            ->whereIn('purpose', [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY])
            ->whereNull('order_id')
            ->whereNotNull('checkout_data')
            ->whereNotNull('invoice_id')
            ->where('status', '!=', StorefrontPayment::STATUS_FAILED)
            // The customer may still be on the payment page in the first minutes.
            ->where('created_at', '<=', now()->subMinutes(3))
            ->where('created_at', '>=', now()->subHours(max(1, (int) $this->option('hours'))))
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        foreach ($candidates as $payment) {
            try {
                $order = app(StorefrontPaymentService::class)->recover($payment);

                if ($order) {
                    $placed++;
                    $this->info("Payment #{$payment->getKey()}: order {$order->order_number} placed.");
                } else {
                    $waiting++;
                }
            } catch (PaymentGatewayCheckFailed $exception) {
                // The gateway could not be asked; the next run tries again. The reason is on the payment.
                $unreachable++;
                $this->warn("Payment #{$payment->getKey()}: the gateway could not be asked ({$exception->getMessage()}).");
            } catch (Throwable $exception) {
                // recover() has already kept the reason on the payment and reported it.
                $failed++;
                $this->warn("Payment #{$payment->getKey()}: {$exception->getMessage()}");
            }
        }

        $this->line("Checked {$candidates->count()}: {$placed} order(s) placed, {$waiting} not paid (yet), {$unreachable} could not be checked (gateway not reached), {$failed} could not be placed.");

        return self::SUCCESS;
    }
}
