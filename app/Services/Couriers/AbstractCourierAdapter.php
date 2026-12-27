<?php

namespace App\Services\Couriers;

use App\Contracts\CourierProviderInterface;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Services\CourierService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class AbstractCourierAdapter implements CourierProviderInterface
{
    public function cancel(CourierBooking $booking): CourierBooking
    {
        return app(CourierService::class)->updateStatus(
            $booking,
            CourierBooking::STATUS_CANCELLED,
            'Courier booking cancelled from ERP.',
        );
    }

    /**
     * The courier's own public page for this parcel (owner request 2026-11-07). A "Tracking URL Template" saved on the
     * provider wins ({tracking_id}, {reference}, {phone}); when none is saved, a courier whose public address is known
     * supplies one through defaultTrackingUrl() (Steadfast has none: its page needs a token only its API gives), so the link and its copy button work without any setup.
     */
    public function trackingUrl(CourierBooking $booking): ?string
    {
        $template = $booking->provider?->settings['tracking_url'] ?? null;

        if (filled($template)) {
            return $booking->tracking_id
                ? str_replace(
                    ['{tracking_id}', '{reference}', '{phone}'],
                    [rawurlencode((string) $booking->tracking_id), rawurlencode((string) $booking->provider_reference), rawurlencode((string) $booking->recipient_phone)],
                    $template,
                )
                : null;
        }

        // The address the courier's own API returned for this parcel (Steadfast's /tl/<token>) beats a guessed pattern.
        if (filled($booking->tracking_link)) {
            return $booking->tracking_link;
        }

        return $booking->tracking_id ? $this->defaultTrackingUrl($booking) : null;
    }

    /** A courier with a known public tracking page overrides this; null means "only the saved template can say". */
    protected function defaultTrackingUrl(CourierBooking $booking): ?string
    {
        return null;
    }

    public function labelUrl(CourierBooking $booking): ?string
    {
        $template = $booking->provider?->settings['label_url'] ?? null;

        return $template
            ? str_replace(['{tracking_id}', '{reference}'], [rawurlencode((string) $booking->tracking_id), rawurlencode((string) $booking->provider_reference)], $template)
            : null;
    }

    public function balance(CourierProvider $provider): ?array
    {
        return null;
    }

    public function returns(CourierBooking $booking, array $data = []): array
    {
        $this->unsupported('return request');
    }

    public function paymentHistory(CourierProvider $provider, array $filters = []): array
    {
        $this->unsupported('payment history');
    }

    public function verifyWebhook(CourierProvider $provider, string $payload, ?string $signature): bool
    {
        // Some couriers' real webhook delivery doesn't sign requests at all
        // (confirm this per-provider once live webhooks are observed).
        // Providers can opt out of signature enforcement via this setting
        // rather than needing a code change once that's confirmed.
        if (($provider->settings['webhook_signature_required'] ?? true) === false) {
            \Illuminate\Support\Facades\Log::warning('Courier webhook accepted without a signature check (switch is off).', ['provider_id' => $provider->getKey()]);

            return true;
        }

        $secret = $provider->credentials['webhook_secret'] ?? null;

        return filled($secret) && filled($signature)
            && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }

    public function signatureHeaderDefault(): string
    {
        return 'X-Courier-Signature';
    }

    public function verifyWebhookRequest(CourierProvider $provider, Request $request): bool
    {
        $header = (string) ($provider->settings['signature_header'] ?? $this->signatureHeaderDefault());

        return $this->verifyWebhook($provider, $request->getContent(), $request->header($header));
    }

    public function webhookSkipReason(array $payload): ?string
    {
        return null;
    }

    protected function unsupported(string $operation): never
    {
        throw ValidationException::withMessages(['courier' => __('The :operation operation is not supported by this courier provider.', ['operation' => __($operation)])]);
    }
}
