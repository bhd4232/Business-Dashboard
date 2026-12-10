<?php

namespace App\Http\Controllers;

use App\Models\StorefrontPayment;
use App\Services\PayStationClient;
use App\Services\CompanyContext;
use App\Services\StorefrontPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Defensive fallback mirroring ZiniPayWebhookController exactly. No public
 * source confirmed a real server-to-server IPN for PayStation (its
 * documented flow is browser-redirect-then-verify via CheckoutController's
 * paymentReturn()), but this costs nothing to have in place in case one
 * exists in practice or gets added later.
 */
class PayStationWebhookController extends Controller
{
    public function __invoke(Request $request, string $payment, StorefrontPaymentService $payments): JsonResponse
    {
        // The gateway calls this with no signed-in user, so no company is chosen
        // and route-model binding would not find the payment. Find it
        // explicitly, then work inside its own company (audit SEC-18).
        $payment = StorefrontPayment::withoutGlobalScopes()->findOrFail($payment);
        app(CompanyContext::class)->set($payment->company);

        $invoiceId = trim((string) ($request->input('invoice_number') ?: $request->input('invoice_id') ?: $payment->invoice_id));
        $transactionId = $request->input('trx_id');

        if ($invoiceId === '') {
            return response()->json(['ok' => true]);
        }

        $setting = $payment->siteSetting();

        if (! $setting || ! PayStationClient::isConfigured($setting)) {
            return response()->json(['ok' => false], 422);
        }

        try {
            $payments->verifyAndFinalize($payment, $setting, $invoiceId, $transactionId);
        } catch (\Throwable $exception) {
            Log::warning('PayStation webhook verification failed', ['payment' => $payment->getKey(), 'error' => $exception->getMessage()]);

            return response()->json(['ok' => false], 502);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * PayStation's own server-to-server notice (its IPN): one address set up per merchant with PayStation, so it
     * carries no payment id -- only the invoice number we sent when the payment was made. The payment is found by
     * that number and then finished exactly like any other return: the gateway is asked again before anything is
     * placed, so a made-up notice completes nothing.
     */
    public function ipn(Request $request, StorefrontPaymentService $payments): JsonResponse
    {
        $invoiceId = trim((string) $request->input('invoice_number'));

        if ($invoiceId === '') {
            return response()->json(['ok' => true]);
        }

        $payment = StorefrontPayment::withoutGlobalScopes()
            ->where('gateway', 'paystation')
            ->where('invoice_id', $invoiceId)
            ->first();

        // Answered with success all the same: PayStation retries on an error, and there is nothing to retry for.
        if (! $payment) {
            return response()->json(['ok' => true]);
        }

        return $this->__invoke($request, (string) $payment->getKey(), $payments);
    }
}
