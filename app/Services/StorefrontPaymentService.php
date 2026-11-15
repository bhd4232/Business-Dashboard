<?php

namespace App\Services;

use App\Models\Order;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class StorefrontPaymentService
{
    public function __construct(
        protected PaymentGatewayResolver $gateways,
        protected StorefrontOrderPlacementService $orders,
    ) {}

    public function verifyAndFinalize(
        StorefrontPayment $payment,
        StorefrontSetting $setting,
        ?string $invoiceId = null,
        ?string $transactionId = null,
    ): ?Order {
        if ($payment->order_id && $payment->status === StorefrontPayment::STATUS_COMPLETED) {
            // A reseller's online advance that completed but was not entered yet (a crash in between) is entered now.
            app(ResellerOwnCourierService::class)->recordOnlinePayment($payment);

            return $payment->order()->withoutGlobalScopes()->first();
        }

        // The invoice this payment was created with always wins. A caller's
        // own value (the webhook body is public and unsigned) is used only
        // when none was stored, and never when it belongs to another payment.
        $invoiceId = trim((string) $payment->invoice_id) ?: trim((string) $invoiceId);

        if ($invoiceId === '') {
            throw new RuntimeException('The payment invoice reference is missing.');
        }

        if ($payment->status !== StorefrontPayment::STATUS_COMPLETED) {
            if ($this->otherPayments($payment)->where('invoice_id', $invoiceId)->exists()) {
                throw new RuntimeException('The invoice reference belongs to another payment.');
            }

            // One gateway payment completes one payment here. The lock keeps
            // two requests that carry the same reference from both passing.
            $completed = Cache::lock('storefront-payment-ref:'.$payment->company_id.':'.$payment->gateway.':'.($transactionId ?: $invoiceId), 60)
                ->block(20, fn (): bool => $this->verify($payment, $setting, $invoiceId, $transactionId));

            if (! $completed) {
                return null;
            }
        }

        // A reseller's own-courier advance paid online: enter it in the order's Payments History (once).
        if ($payment->purpose === StorefrontPayment::PURPOSE_RESELLER_ADVANCE) {
            app(ResellerOwnCourierService::class)->recordOnlinePayment($payment->fresh());
        }

        if (in_array($payment->purpose, [
            StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE,
            StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY,
        ], true)) {
            return $this->orders->placePaidCheckout($payment->fresh());
        }

        return $payment->order()->withoutGlobalScopes()->first();
    }

    /** Asks the gateway and stores the result. True when the payment is now completed. */
    protected function verify(StorefrontPayment $payment, StorefrontSetting $setting, string $invoiceId, ?string $transactionId): bool
    {
        // Verify with the gateway this payment was actually created
        // with ($payment->gateway) — never the setting's *currently*
        // selected gateway, so an admin switching gateways mid-flight
        // can't break a payment already in progress.
        $verified = $this->gateways->byKey($payment->gateway)->verifyPayment($setting, $invoiceId, $transactionId);
        $status = strtoupper((string) ($verified['status'] ?? ''));
        $amountMatches = abs(((float) ($verified['amount'] ?? 0)) - (float) $payment->amount) < 0.01;

        if ($status === 'FAILED') {
            $payment->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => $verified]);

            return false;
        }

        if ($status !== 'COMPLETED' || ! $amountMatches) {
            return false;
        }

        $verifiedTransaction = trim((string) ($verified['transaction_id'] ?? ''));

        if ($verifiedTransaction !== '' && $this->otherPayments($payment)
            ->where('transaction_id', $verifiedTransaction)
            ->where('status', StorefrontPayment::STATUS_COMPLETED)
            ->exists()) {
            throw new RuntimeException('The gateway transaction was already used for another payment.');
        }

        $payment->update([
            'status' => StorefrontPayment::STATUS_COMPLETED,
            'invoice_id' => $invoiceId,
            'payment_method' => $verified['payment_method'] ?? null,
            'transaction_id' => $verified['transaction_id'] ?? null,
            'payload' => $verified,
        ]);

        return true;
    }

    /** Every other payment of the same company and gateway. */
    protected function otherPayments(StorefrontPayment $payment): Builder
    {
        return StorefrontPayment::withoutGlobalScopes()
            ->where('company_id', $payment->company_id)
            ->where('gateway', $payment->gateway)
            ->whereKeyNot($payment->getKey());
    }
}
