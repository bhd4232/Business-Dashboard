<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\StorefrontPayment;
use App\Models\StorefrontSetting;
use App\Support\PaymentGatewayCheckFailed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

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
            try {
                return $this->orders->placePaidCheckout($payment->fresh());
            } catch (Throwable $exception) {
                // The customer's money is taken but the order could not be made: keep the reason on the
                // payment (the Payments list shows it) and tell the staff, instead of only a log line.
                $this->recordProblem($payment, 'placement_error', $exception->getMessage());
                report($exception);

                throw $exception;
            }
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
        try {
            $verified = $this->gateways->byKey($payment->gateway)->verifyPayment($setting, $invoiceId, $transactionId);
        } catch (Throwable $exception) {
            // Nothing is known about the payment: say so (it is neither paid nor unpaid), and keep the reason for
            // the Payments list instead of the previous, now stale, answer.
            $this->recordProblem($payment, 'last_check', 'The gateway could not be asked: '.$exception->getMessage());

            throw new PaymentGatewayCheckFailed($exception->getMessage(), 0, $exception);
        }

        $status = strtoupper((string) ($verified['status'] ?? ''));
        $amountMatches = abs(((float) ($verified['amount'] ?? 0)) - (float) $payment->amount) < 0.01;

        if ($status === 'FAILED') {
            $payment->update(['status' => StorefrontPayment::STATUS_FAILED, 'payload' => $verified]);

            return false;
        }

        if ($status !== 'COMPLETED' || ! $amountMatches) {
            // Say why this check did not complete the payment (e.g. the gateway reports another amount).
            $this->recordProblem($payment, 'last_check', $status !== 'COMPLETED'
                ? 'The gateway reports the status "'.$status.'"'.(filled($verified['message'] ?? null) ? ' ('.$verified['message'].')' : '').'.'
                : 'The gateway reports the amount '.($verified['amount'] ?? '?').' but this payment is for '.$payment->amount.'.');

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

    /** Keeps a short reason (and when) in the payment's payload, for the Payments list. */
    public function recordProblem(StorefrontPayment $payment, string $key, string $message): void
    {
        try {
            $fresh = StorefrontPayment::withoutGlobalScopes()->find($payment->getKey());

            if (! $fresh) {
                return;
            }

            $payload = is_array($fresh->payload) ? $fresh->payload : [];
            $payload[$key] = ['message' => Str::limit($message, 400), 'at' => now()->toIso8601String()];
            $fresh->update(['payload' => $payload]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Tries once more to finish a checkout payment that has no order: asks the gateway, and when the money is
     * there, places the order. Returns the order, or null when the gateway does not confirm the payment.
     *
     * @throws Throwable when the money is confirmed but the order still cannot be placed
     */
    public function recover(StorefrontPayment $payment): ?Order
    {
        $setting = $payment->siteSetting();

        if (! $setting) {
            throw new RuntimeException('The site of this payment is gone.');
        }

        app(CompanyContext::class)->set($payment->company()->withoutGlobalScopes()->firstOrFail());

        return $this->verifyAndFinalize($payment->fresh(), $setting);
    }

    /** The manual (Send Money / bank / merchant QR) gateways a person checks by hand; never confirmed automatically. */
    public const MANUAL_GATEWAYS = ['manual', 'manual_bkash', 'manual_nagad'];

    /**
     * Staff checked a website customer's manual payment (Send Money, merchant QR, bank) and it arrived (owner rule
     * 2026-12-17: a manual payment is only ever verified by a person). The payment is marked verified with the amount
     * that really arrived, and that amount goes into the order's Payments History, into the account it was paid to, so
     * the order's due, the courier's collection amount, the account's balance and the customer's balance all follow.
     * Anything above the order total stays with the customer as credit (CustomerCreditService).
     */
    public function verifyManual(StorefrontPayment $payment, float $received, ?int $accountId = null): StorefrontPayment
    {
        return DB::transaction(function () use ($payment, $received, $accountId): StorefrontPayment {
            $payment = StorefrontPayment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $received = round($received, 2);

            if ($payment->status !== StorefrontPayment::STATUS_PENDING
                || $payment->purpose === StorefrontPayment::PURPOSE_RESELLER_ADVANCE
                || ! in_array($payment->gateway, self::MANUAL_GATEWAYS, true)) {
                throw ValidationException::withMessages(['payment' => __('Only a manual payment that is still waiting can be verified here.')]);
            }

            if ($received <= 0) {
                throw ValidationException::withMessages(['amount' => __('Enter the amount received.')]);
            }

            $payment->update(['status' => StorefrontPayment::STATUS_COMPLETED, 'amount' => $received]);

            $order = $payment->order_id ? Order::query()->find($payment->order_id) : null;
            $marker = StorefrontOrderPlacementService::paymentMarker($payment);

            if ($order !== null && ! OrderPayment::query()->where('order_id', $order->getKey())->where('note', 'like', '%'.$marker.'%')->exists()) {
                $due = round(max((float) $order->total_amount - (float) $order->payments()->sum('amount'), 0), 2);

                OrderPayment::query()->create([
                    'company_id' => $order->company_id,
                    'order_id' => $order->getKey(),
                    'type' => $received >= $due ? OrderPayment::TYPE_FINAL : OrderPayment::TYPE_ADVANCE,
                    'method' => 'mobile_banking',
                    'account_id' => $accountId,
                    'amount' => $received,
                    'note' => trim('Website payment verified by hand. '
                        .($payment->paymentMethod?->name ? $payment->paymentMethod->name.', ' : '')
                        .(filled($payment->payment_method) ? 'sender '.$payment->payment_method.', ' : '')
                        .(filled($payment->transaction_id) ? 'transaction '.$payment->transaction_id.' ' : '')
                        .$marker),
                ]);
            }

            return $payment->fresh();
        });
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
