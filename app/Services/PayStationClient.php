<?php

namespace App\Services;

use App\Contracts\PaymentGatewayClient;
use App\Models\StorefrontSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Client for the PayStation (paystation.com.bd) hosted-checkout API.
 *
 * Endpoint shapes below were verified this session against the actual
 * source of two independent open-source integrations (the `xenon/paystation`
 * Composer package and a Laravel example app built on it) — paystation.com.bd
 * blocked automated fetches of its own documentation page. Two things
 * remain genuinely unconfirmed and are marked with TODOs: whether the
 * request body must be JSON (assumed here, matching Laravel's Http default)
 * or form-encoded, and whether a `callback_url` that already carries its
 * own `?expires=&signature=` query string survives PayStation's redirect
 * intact (`&invoice_number=...` appended) or gets corrupted. Both must be
 * confirmed against a real PayStation sandbox account before relying on
 * this in production.
 *
 * - POST {base}/grant-token          headers: merchantId, password -> {token}
 * - POST {base}/create-payment       header: token -> {status, payment_url}
 * - POST {base}/retrive-transaction  header: token -> {trx_status, payment_amount, trx_id, payment_method}
 * - POST {base}/transaction-status   header: merchantId (NOT token), form body invoice_number -> {data: {trx_status, ...}}
 *
 * Unlike ZiniPay, PayStation only accepts ONE callback URL (no separate
 * success/cancel/webhook URLs) and never echoes back an invoice/payment
 * identifier — the merchant must invent and remember its own invoice_number.
 */
class PayStationClient implements PaymentGatewayClient
{
    public const DEFAULT_BASE_URL = 'https://api.paystation.com.bd';

    public static function isConfigured(StorefrontSetting $setting): bool
    {
        return (bool) $setting->online_payment_enabled
            && filled(data_get($setting->payment_credentials, 'paystation_merchant_id'))
            && filled(data_get($setting->payment_credentials, 'paystation_password'));
    }

    public function createPayment(
        StorefrontSetting $setting,
        float $amount,
        string $customerName,
        ?string $customerEmail,
        string $customerPhone,
        string $customerAddress,
        string $redirectUrl,
        string $cancelUrl,
        string $webhookUrl,
        string $merchantReference,
        array $metadata = [],
    ): array {
        // PayStation has no separate cancel/webhook URL — $cancelUrl and
        // $webhookUrl are unused; $redirectUrl doubles as the one
        // callback_url for both success and failure (verifyPayment always
        // re-confirms the real status server-side before finalizing).
        $response = Http::timeout(30)
            ->withHeaders(['token' => $this->token($setting)])
            ->post($this->baseUrl($setting).'/create-payment', [
                // TODO: verify JSON vs Http::asForm() against a real sandbox call.
                'invoice_number' => $merchantReference,
                'currency' => 'BDT',
                'payment_amount' => round($amount, 2),
                'reference' => (string) ($metadata['purpose'] ?? 'storefront_checkout'),
                'cust_name' => $customerName,
                'cust_phone' => $customerPhone,
                'cust_email' => $customerEmail ?: 'noreply@example.com',
                'cust_address' => $customerAddress,
                'callback_url' => $redirectUrl,
            ]);

        $paymentUrl = (string) $response->json('payment_url', '');

        if ($response->failed() || (string) $response->json('status') !== 'success' || $paymentUrl === '') {
            throw new RuntimeException('PayStation payment could not be created: '.((string) $response->json('message', 'HTTP '.$response->status())));
        }

        // PayStation never returns its own invoice/payment id — echo back
        // the reference we generated and sent, since that's what
        // retrive-transaction needs later.
        return [
            'payment_url' => $paymentUrl,
            'invoice_id' => $merchantReference,
        ];
    }

    public function verifyPayment(StorefrontSetting $setting, string $invoiceId, ?string $transactionId = null): array
    {
        // With the transaction reference the customer's browser brought back, PayStation is asked with it. The
        // reference is missing when the customer closed the page after paying, and always when the recovery job
        // or PayStation's own notice asks later; then the payment is found by its invoice number alone. Either way
        // the other lookup is the second try when the first answers with no transaction status or fails.
        $raw = [];
        $failure = null;

        foreach (filled($transactionId) ? ['reference', 'invoice'] : ['invoice'] as $how) {
            try {
                $raw = $how === 'reference'
                    ? $this->retrieveTransaction($setting, $invoiceId, (string) $transactionId)
                    : $this->lookupByInvoice($setting, $invoiceId);
            } catch (RuntimeException $exception) {
                $failure = $exception;

                continue;
            }

            if (filled($raw['trx_status'] ?? null)) {
                break;
            }
        }

        // Nothing could even be asked: say so rather than pretend the payment is merely not found.
        if ($raw === [] && $failure !== null) {
            throw $failure;
        }

        // Normalize PayStation's own field names to the shared shape
        // StorefrontPaymentService::verifyAndFinalize() expects (uppercase
        // COMPLETED/FAILED 'status', 'amount', 'transaction_id') — it reads
        // these keys gateway-agnostically, so all three must be mapped here,
        // not just status.
        $trxStatus = strtoupper(trim((string) ($raw['trx_status'] ?? '')));
        $raw['status'] = match ($trxStatus) {
            // A paid transaction is "Success" in PayStation's SDK samples but "SUCCESSFUL" on the live site
            // (owner's screenshot, 2026-12-11: SUCCESSFUL on a Tk 70 payment that stayed pending here).
            'SUCCESS', 'SUCCESSFUL' => 'COMPLETED',
            'FAILED' => 'FAILED',
            default => $trxStatus,
        };
        $raw['amount'] = $raw['payment_amount'] ?? null;
        $raw['transaction_id'] = $raw['trx_id'] ?? null;

        return $raw;
    }

    /**
     * POST {base}/transaction-status, the merchant ID in a `merchantId` HEADER and only `invoice_number` in a
     * form-encoded body (PayStation's Python SDK). The `token` header the other calls use is NOT accepted here: a
     * request with it answers "Invalid Merchant ID" (seen on a real payment 2026-12-10, and reproduced against
     * the live endpoint), so every payment checked that way stayed "Pending" in the ERP although PayStation had the
     * money. Answers: {status_code, status, message, data: {invoice_number, trx_status, trx_id, payment_amount,
     * payment_method, order_date_time, ...}}.
     *
     * @return array<string, mixed>
     */
    protected function lookupByInvoice(StorefrontSetting $setting, string $invoiceId): array
    {
        $response = $this->send(fn (): Response => $this->lookupRequest()
            ->asForm()
            ->withHeaders(['merchantId' => $this->credential($setting, 'paystation_merchant_id')])
            ->post($this->baseUrl($setting).'/transaction-status', ['invoice_number' => $invoiceId]));

        if ($response->failed()) {
            throw new RuntimeException('PayStation verification failed (HTTP '.$response->status().').');
        }

        return $this->flatten((array) $response->json());
    }

    /**
     * POST {base}/retrive-transaction with the invoice number and the transaction reference, authenticated by a
     * token (PayStation's PHP SDK). Used first when the browser brought the reference back.
     *
     * @return array<string, mixed>
     */
    protected function retrieveTransaction(StorefrontSetting $setting, string $invoiceId, string $transactionId): array
    {
        $response = $this->send(fn (): Response => $this->lookupRequest()
            ->withHeaders(['token' => $this->token($setting)])
            ->post($this->baseUrl($setting).'/retrive-transaction', [
                'invoice_number' => $invoiceId,
                'trx_id' => $transactionId,
            ]));

        if ($response->failed()) {
            throw new RuntimeException('PayStation verification failed (HTTP '.$response->status().').');
        }

        return $this->flatten((array) $response->json());
    }

    /**
     * Some answers carry the transaction under "data"; its fields are lifted to the top level.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function flatten(array $raw): array
    {
        return $raw + (array) ($raw['data'] ?? []);
    }

    /**
     * PayStation's reference SDK fetches a fresh token for every single
     * operation rather than caching one — mirrored here to avoid any token
     * expiry/caching bugs; the extra round-trip is a low-frequency,
     * low-volume cost (one hosted checkout per customer order).
     */
    protected function token(StorefrontSetting $setting): string
    {
        $response = $this->send(fn (): Response => $this->lookupRequest()
            ->withHeaders([
                'merchantId' => $this->credential($setting, 'paystation_merchant_id'),
                'password' => $this->credential($setting, 'paystation_password'),
            ])
            ->post($this->baseUrl($setting).'/grant-token'));

        $token = (string) $response->json('token', '');

        if ($response->failed() || $token === '') {
            throw new RuntimeException('PayStation authentication failed: '.((string) $response->json('message', 'HTTP '.$response->status())));
        }

        return $token;
    }

    /**
     * A read-only call (a token, a payment lookup): a connection that cannot be made is tried again twice, since a
     * production server's route to PayStation timed out once on a real payment (2026-12-10, "cURL error 28 ...
     * grant-token") and the whole check was lost. Creating a payment is never retried: that is not repeatable.
     */
    protected function lookupRequest(): PendingRequest
    {
        return Http::timeout(30)
            ->connectTimeout(15)
            ->retry(3, 500, fn (\Throwable $exception): bool => $exception instanceof ConnectionException, throw: false);
    }

    /** Runs a request; a connection that still fails is reported as a plain, readable error. */
    protected function send(\Closure $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            throw new RuntimeException('PayStation could not be reached: '.Str::limit($exception->getMessage(), 200), 0, $exception);
        }
    }

    protected function credential(StorefrontSetting $setting, string $key): string
    {
        $value = (string) data_get($setting->payment_credentials, $key, '');

        if ($value === '') {
            throw new RuntimeException("PayStation {$key} is not configured in the storefront settings.");
        }

        return $value;
    }

    protected function baseUrl(StorefrontSetting $setting): string
    {
        return rtrim((string) data_get($setting->payment_credentials, 'paystation_base_url') ?: self::DEFAULT_BASE_URL, '/');
    }
}
