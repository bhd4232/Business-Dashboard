<?php

namespace App\Services\Meta;

use App\Models\Company;
use App\Models\ConversationChannel;
use Illuminate\Support\Arr;

/**
 * Completes a Meta Embedded Signup (Coexistence) connection: exchanges the
 * short-lived authorization code the JS popup returned for a long-lived
 * access token, creates or updates the ConversationChannel for the connected
 * WhatsApp Business App number, subscribes its webhooks and asks Meta for the
 * phone app's contacts and chat history (Meta allows 24 hours for that).
 * The number is already registered with WhatsApp, so it is never registered
 * again here. Reuses the existing manual-entry pipeline entirely from there on
 * - MetaWebhookController/StoreIncomingMessageJob/ConversationMessengerService
 * branch on provider === 'whatsapp', not on how the channel was connected.
 */
class EmbeddedSignupService
{
    public function __construct(
        protected MetaGraphService $graph,
        protected EmbeddedSignupSettingsService $settings,
    ) {}

    /**
     * @return array{channels: array<int, ConversationChannel>, problems: array<int, string>} problems: why a sync did not start
     */
    public function complete(
        Company $company,
        string $code,
        string $wabaId,
        ?string $phoneNumberId = null,
        ?string $displayName = null,
    ): array {
        $settings = $this->settings->all($company);

        if (blank($settings['app_id']) || blank($settings['app_secret'])) {
            throw new MetaGraphException('Save the Meta App ID and App Secret above before connecting a number.');
        }

        $accessToken = $this->graph->exchangeEmbeddedSignupCode(
            (string) $settings['app_id'],
            (string) $settings['app_secret'],
            $code,
        );

        $channels = [];
        $problems = [];

        foreach ($this->numbersToConnect($company, $wabaId, trim((string) $phoneNumberId), $accessToken) as $number) {
            $channel = $this->saveChannel($company, $wabaId, $number, $accessToken, $settings, $displayName);
            $channels[] = $channel;
            array_push($problems, ...$this->requestSync($channel, again: true));
        }

        return ['channels' => $channels, 'problems' => array_values(array_unique($problems))];
    }

    /**
     * Subscribes the webhooks, then asks for the contacts and the chat history.
     * With $again (a number that was just connected) both are asked for again;
     * a refusal is then ignored for one Meta had already accepted earlier.
     *
     * @return array<int, string> why something did not start
     */
    public function requestSync(ConversationChannel $channel, bool $again = false): array
    {
        try {
            $this->graph->subscribeWhatsApp($channel);
        } catch (MetaGraphException $exception) {
            return [$exception->getMessage()];
        }

        // What an earlier history sync reported. For a number that was just
        // connected it is cleared before asking, because the new history can
        // start arriving while Meta is still answering.
        $earlier = array_filter(Arr::only($channel->businessAppSync(), ['history_progress', 'history_declined_at']));

        if ($again) {
            $channel->updateBusinessAppSync(fn (array $state): array => Arr::except($state, ['history_progress', 'history_declined_at']));
        }

        $problems = [];

        foreach (ConversationChannel::BUSINESS_APP_SYNC_STEPS as $step) {
            $accepted = filled(data_get($channel->businessAppSync(), $step.'.requested_at'));

            if ($accepted && ! $again) {
                continue;
            }

            try {
                $requestId = $this->graph->requestBusinessAppSync($channel, $step);
            } catch (MetaGraphException $exception) {
                if (! $accepted) {
                    $problems[] = $exception->getMessage();
                } elseif ($step === 'history') {
                    // Refused as already asked: what was reported before still stands.
                    $channel->updateBusinessAppSync(fn (array $state): array => [...$earlier, ...$state]);
                }

                continue;
            }

            $channel->updateBusinessAppSync(fn (array $state): array => [
                ...$state,
                $step => ['requested_at' => now()->toIso8601String(), 'request_id' => $requestId],
            ]);
        }

        if ($problems === []) {
            $channel->clearDiagnosticError('coexistence_sync');
        } else {
            $channel->recordDiagnosticError(implode(' ', array_unique($problems)), 'coexistence_sync');
        }

        return $problems;
    }

    /**
     * The numbers this connection is about. The Business App finish message can
     * name only the account, so its numbers are read and those used in the phone
     * app are kept; new ones come first, otherwise it is a reconnect.
     *
     * @return array<int, array{id: string, display_phone_number: ?string, verified_name: ?string}>
     */
    protected function numbersToConnect(Company $company, string $wabaId, string $phoneNumberId, string $accessToken): array
    {
        if ($phoneNumberId !== '') {
            return [$this->number($phoneNumberId, $this->details($phoneNumberId, $accessToken))];
        }

        $onPhoneApp = [];
        $unknown = [];

        foreach (array_slice($this->graph->whatsappPhoneNumbers($wabaId, $accessToken), 0, 10) as $listed) {
            $details = $this->details((string) $listed['id'], $accessToken);
            $number = $this->number((string) $listed['id'], [...$listed, ...$details]);

            if (($details['is_on_biz_app'] ?? null) === true) {
                $onPhoneApp[] = $number;
            } elseif (! array_key_exists('is_on_biz_app', $details)) {
                $unknown[] = $number;
            }
        }

        // When Meta does not say, a single number is still the one that was just connected.
        $candidates = $onPhoneApp !== [] ? $onPhoneApp : (count($unknown) === 1 ? $unknown : []);

        if ($candidates === []) {
            throw new MetaGraphException(__('No WhatsApp Business app number was found on this WhatsApp account. Finish connecting the number in Meta\'s window, then try again.'));
        }

        $connected = ConversationChannel::withoutGlobalScopes()->withoutTrashed()
            ->where('company_id', $company->getKey())
            ->where('provider', 'whatsapp')
            ->whereIn('external_id', array_column($candidates, 'id'))
            ->pluck('external_id')
            ->all();
        $new = array_values(array_filter($candidates, fn (array $number): bool => ! in_array($number['id'], $connected, true)));

        return $new !== [] ? $new : $candidates;
    }

    /** @return array<string, mixed> empty when Meta does not answer: these details help but are not required */
    protected function details(string $phoneNumberId, string $accessToken): array
    {
        try {
            return $this->graph->whatsappPhoneNumber($phoneNumberId, $accessToken);
        } catch (MetaGraphException) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{id: string, display_phone_number: ?string, verified_name: ?string}
     */
    protected function number(string $id, array $details): array
    {
        return [
            'id' => $id,
            'display_phone_number' => $details['display_phone_number'] ?? null,
            'verified_name' => $details['verified_name'] ?? null,
        ];
    }

    /**
     * @param  array{id: string, display_phone_number: ?string, verified_name: ?string}  $number
     * @param  array<string, mixed>  $settings
     */
    protected function saveChannel(Company $company, string $wabaId, array $number, string $accessToken, array $settings, ?string $displayName): ConversationChannel
    {
        // Including Trash: the Phone Number ID is unique, so reconnecting a number
        // whose channel is there brings it back instead of adding one nobody can see.
        $channel = ConversationChannel::withoutGlobalScopes()->withTrashed()->firstOrNew(
            ['company_id' => $company->getKey(), 'provider' => 'whatsapp', 'external_id' => $number['id']],
        );

        // A name and lead setting already chosen for this channel are kept.
        if (! $channel->exists) {
            $channel->display_name = filled($displayName) ? $displayName : ($number['verified_name'] ?: 'WhatsApp Business App');
            $channel->auto_create_leads = true;
        }

        $channel->fill([
            'connection_type' => 'coexistence',
            'waba_id' => $wabaId,
            'access_token' => $accessToken,
            // The app secret/verify token verify inbound webhook signatures
            // and the GET handshake - both are the same app-level values
            // used for the code exchange above, so every channel connected
            // through this app can be verified the same way.
            'app_secret' => $settings['app_secret'],
            'verify_token' => $settings['verify_token'],
            'is_active' => true,
            'business_app_sync' => [
                ...$channel->businessAppSync(),
                ...array_filter(['display_phone_number' => $number['display_phone_number']]),
                'connected_at' => now()->toIso8601String(),
            ],
        ])->save();

        if ($channel->trashed()) {
            $channel->restore();
        }

        return $channel;
    }
}
