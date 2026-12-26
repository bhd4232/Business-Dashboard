<?php

namespace App\Services\Meta;

use App\Models\Company;
use App\Models\ConversationChannel;
use Illuminate\Support\Facades\Log;

/**
 * Completes a Meta Embedded Signup (Coexistence) connection: exchanges the
 * short-lived authorization code the JS popup returned for a long-lived
 * access token, then creates or updates the ConversationChannel row for the
 * connected WhatsApp Business App number. Reuses the existing manual-entry
 * pipeline entirely from here on - MetaWebhookController/StoreIncomingMessageJob
 * /ConversationMessengerService branch on provider === 'whatsapp', not on how
 * the channel was connected.
 *
 * A Business app number is already registered on WhatsApp, so it is never sent
 * to the Cloud API /register step (Meta's onboarding guide says to skip it).
 */
class EmbeddedSignupService
{
    /** How the popup ends for a number that is already on the WhatsApp Business app. */
    public const BUSINESS_APP_FINISH_EVENT = 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';

    public function __construct(
        protected MetaGraphService $graph,
        protected EmbeddedSignupSettingsService $settings,
    ) {}

    public function complete(
        Company $company,
        string $code,
        string $wabaId,
        string $phoneNumberId = '',
        ?string $displayName = null,
        bool $isBusinessApp = false,
    ): ConversationChannel {
        $settings = $this->settings->all($company);

        if (blank($settings['app_id']) || blank($settings['app_secret'])) {
            throw new MetaGraphException('Save the Meta App ID and App Secret above before connecting a number.');
        }

        $accessToken = $this->graph->exchangeEmbeddedSignupCode(
            (string) $settings['app_id'],
            (string) $settings['app_secret'],
            $code,
        );

        $number = null;

        // A Business app onboarding returns only the WABA ID.
        if ($phoneNumberId === '') {
            $connected = ConversationChannel::withoutGlobalScopes()->withoutTrashed()
                ->where('company_id', $company->getKey())
                ->where('provider', 'whatsapp')
                ->pluck('external_id')
                ->all();
            $number = $this->graph->businessAppPhoneNumber($wabaId, $accessToken, $connected);
            $phoneNumberId = $number['id'];
            $displayName = filled($displayName) ? $displayName : $number['verified_name'];
        }

        $channel = ConversationChannel::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->getKey(), 'provider' => 'whatsapp', 'external_id' => $phoneNumberId],
            [
                'connection_type' => 'coexistence',
                'waba_id' => $wabaId,
                'display_name' => filled($displayName) ? $displayName : 'WhatsApp Business App',
                'access_token' => $accessToken,
                // The app secret/verify token verify inbound webhook signatures
                // and the GET handshake - both are the same app-level values
                // used for the code exchange above, so every channel connected
                // through this app can be verified the same way.
                'app_secret' => $settings['app_secret'],
                'verify_token' => $settings['verify_token'],
                'auto_create_leads' => true,
                'is_active' => true,
            ],
        );

        // The scope-free lookup above also finds this number's row in Trash (the
        // Phone Number ID is unique), so reconnecting the number brings the
        // channel back instead of leaving a live connection that nobody can see.
        if ($channel->trashed()) {
            $channel->restore();
        }

        // A new onboarding: Meta accepts both one-time syncs afresh, for 24 hours
        // from now. Saved before subscribing, so a failure can be retried.
        if ($isBusinessApp) {
            $channel->updateBusinessAppSync(fn (array $state): array => [
                ...array_filter([
                    'display_phone_number' => $number['display_phone_number'] ?? ($state['display_phone_number'] ?? null),
                ]),
                'connected_at' => now()->toIso8601String(),
            ]);
        }

        $this->graph->subscribeWhatsApp($channel);

        return $channel;
    }

    /**
     * Requests the Business app's contacts, then its chat history (the order
     * Meta documents): the data arrives as webhooks, and Meta accepts each
     * request only once, in the first 24 hours. What it accepted is noted on
     * the channel, so asking again only repeats what is still missing.
     */
    public function syncBusinessAppData(ConversationChannel $channel): void
    {
        if ($channel->webhook_subscribed_at === null) {
            $this->graph->subscribeWhatsApp($channel);
        }

        try {
            foreach (ConversationChannel::BUSINESS_APP_SYNC_STEPS as $syncType) {
                if (filled(data_get($channel->businessAppSync(), $syncType.'.requested_at'))) {
                    continue;
                }

                $requestId = $this->graph->requestBusinessAppData($channel, $syncType);

                Log::info('WhatsApp Business app sync requested.', [
                    'channel_id' => $channel->getKey(),
                    'sync_type' => $syncType,
                    'request_id' => $requestId,
                ]);
                $channel->updateBusinessAppSync(fn (array $state): array => [
                    ...$state,
                    $syncType => ['requested_at' => now()->toIso8601String(), 'request_id' => $requestId],
                ]);
            }
        } catch (MetaGraphException $exception) {
            $channel->recordDiagnosticError($exception->getMessage(), 'connection');

            throw $exception;
        }

        $channel->clearDiagnosticError('connection');
    }
}
