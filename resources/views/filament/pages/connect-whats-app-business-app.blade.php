<x-filament-panels::page class="zz-connect-wa-page">
    <div class="zz-connect-wa">
        <x-filament::section
            class="zz-connect-wa-card"
            icon="heroicon-o-key"
            :heading="\App\Support\InfoTip::heading(__('Meta App Credentials'), __('One-time setup: the Meta Developer App used for Embedded Signup. These are also copied onto every WhatsApp Business App number connected below, so their inbound webhooks verify correctly.').' '.__('In that app, set the webhook callback URL to :url and add this site under Facebook Login for Business → Settings.', ['url' => url('/webhooks/meta')]))"
            compact
        >
            <div class="zz-connect-wa-fields">
                <div class="zz-connect-wa-field">
                    <div class="zz-connect-wa-label">
                        <label for="meta-app-id">{{ __('Meta App ID') }}</label>
                        <x-info-tip :text="__('The ID of the Meta Developer App that owns Embedded Signup.')" />
                    </div>
                    <x-filament::input.wrapper :valid="! $errors->has('settings.app_id')">
                        <x-filament::input id="meta-app-id" type="text" wire:model="settings.app_id" placeholder="123456789012345" autocomplete="off" />
                    </x-filament::input.wrapper>
                    @error('settings.app_id')
                        <p class="zz-connect-wa-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="zz-connect-wa-field">
                    <div class="zz-connect-wa-label">
                        <label for="meta-app-secret">{{ __('App Secret') }}</label>
                        @if ($settings['has_app_secret'] ?? false)
                            <x-filament::badge color="success" size="sm">{{ __('Saved') }}</x-filament::badge>
                        @endif
                        <x-info-tip :text="__('Stored encrypted per company and used to verify inbound webhook signatures. Leave it blank to keep the saved secret.')" />
                    </div>
                    <x-filament::input.wrapper :valid="! $errors->has('settings.app_secret')">
                        <x-filament::input id="meta-app-secret" type="password" wire:model="settings.app_secret" placeholder="{{ ($settings['has_app_secret'] ?? false) ? '••••••••' : '' }}" autocomplete="new-password" />
                    </x-filament::input.wrapper>
                    @error('settings.app_secret')
                        <p class="zz-connect-wa-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="zz-connect-wa-field">
                    <div class="zz-connect-wa-label">
                        <label for="meta-config-id">{{ __('Embedded Signup Configuration ID') }}</label>
                        <x-info-tip :text="__('Optional for now; add it once App Review is approved. Find it in the App Dashboard → WhatsApp → Embedded Signup.')" />
                    </div>
                    <x-filament::input.wrapper :valid="! $errors->has('settings.config_id')">
                        <x-filament::input id="meta-config-id" type="text" wire:model="settings.config_id" placeholder="{{ __('From App Dashboard → WhatsApp → Embedded Signup') }}" autocomplete="off" />
                    </x-filament::input.wrapper>
                    @error('settings.config_id')
                        <p class="zz-connect-wa-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="zz-connect-wa-field">
                    <div class="zz-connect-wa-label">
                        <label for="meta-verify-token">{{ __('Webhook Verify Token') }}</label>
                        <x-info-tip :text="__('A shared secret you also set in the App Dashboard\'s Webhooks config.')" />
                    </div>
                    <x-filament::input.wrapper :valid="! $errors->has('settings.verify_token')">
                        <x-filament::input id="meta-verify-token" type="text" wire:model="settings.verify_token" placeholder="{{ __('A shared secret you also set in the App Dashboard\'s Webhooks config') }}" autocomplete="off" />
                    </x-filament::input.wrapper>
                    @error('settings.verify_token')
                        <p class="zz-connect-wa-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <x-slot name="footer">
                <div class="zz-connect-wa-actions">
                    <x-filament::button wire:click="save" icon="heroicon-m-check">
                        {{ __('Save settings') }}
                    </x-filament::button>
                </div>
            </x-slot>
        </x-filament::section>

        <x-filament::section
            class="zz-connect-wa-card zz-connect-wa-number-card"
            icon="heroicon-o-device-phone-mobile"
            :heading="\App\Support\InfoTip::heading(__('Connect a Number'), __('Connects your existing WhatsApp Business App number the way WhatsApp Web connects a device — the phone app keeps working, and this Inbox gains the same replies plus up to ~180 days of synced history.').' '.__('Before connecting: Meta offers this only to a Tech Provider or Solution Partner app; the phone needs WhatsApp Business app 2.24.17 or newer; and the Meta app\'s WhatsApp Business Account webhooks must include messages, history, smb_app_state_sync and smb_message_echoes. Connecting unlinks WhatsApp Web and other linked devices; link them again afterwards.'))"
            compact
        >
            @if (! ($settings['ready'] ?? false))
                <x-filament::callout
                    color="warning"
                    icon="heroicon-o-exclamation-circle"
                    :heading="__('Meta setup is not complete')"
                    :description="__('Save the Meta App ID, App Secret, and Configuration ID above first.')"
                />
            @else
                <div
                    class="zz-connect-wa-number"
                    x-data="{
                        ready: false,
                        _signupData: null,
                        _signupEvent: null,
                        init() {
                            const start = () => {
                                FB.init({ appId: @js($settings['app_id']), autoLogAppEvents: true, xfbml: true, version: @js($settings['graph_api_version']) });
                                this.ready = true;
                            };

                            // The panel is a single-page app: once the SDK is loaded
                            // it does not call fbAsyncInit again.
                            if (window.FB) {
                                start();

                                return;
                            }

                            window.fbAsyncInit = start;

                            if (! document.getElementById('facebook-jssdk')) {
                                const script = document.createElement('script');
                                script.id = 'facebook-jssdk';
                                script.src = 'https://connect.facebook.net/en_US/sdk.js';
                                script.async = true;
                                script.defer = true;
                                document.body.appendChild(script);
                            }
                        },
                        onMetaMessage(event) {
                            // Meta may answer from www., web. or m.facebook.com
                            // (web.facebook.com is common in Bangladesh), so accept
                            // any https facebook.com host, not one exact origin.
                            let originHost = '';

                            try {
                                const origin = new URL(event.origin);
                                originHost = origin.protocol === 'https:' ? origin.hostname : '';
                            } catch (error) {
                                return;
                            }

                            if (! (originHost === 'facebook.com' || originHost.endsWith('.facebook.com')) || typeof event.data !== 'string') {
                                return;
                            }

                            let payload;

                            try {
                                payload = JSON.parse(event.data);
                            } catch (error) {
                                return;
                            }

                            if (payload.type !== 'WA_EMBEDDED_SIGNUP') {
                                return;
                            }

                            const data = payload.data ?? {};

                            // A number already on the WhatsApp Business app finishes with
                            // the last of these, which carries no phone_number_id.
                            if (['FINISH', 'FINISH_ONLY_WABA', 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'].includes(payload.event)) {
                                this._signupData = data;
                                this._signupEvent = payload.event;
                            } else if (payload.event === 'CANCEL' || payload.event === 'ERROR') {
                                $wire.reportSignupProblem(data.current_step ?? null, data.error_message ?? null, data.error_code ? String(data.error_code) : null, data.session_id ?? null);
                            }
                        },
                        launch() {
                            this._signupData = null;
                            this._signupEvent = null;

                            FB.login((response) => {
                                const code = response?.authResponse?.code;

                                if (! code) {
                                    return;
                                }

                                // The popup's finish message can arrive just after
                                // this callback; wait up to 5 seconds for it.
                                let waited = 0;
                                const submit = () => {
                                    if (! this._signupData && waited < 5000) {
                                        waited += 250;
                                        setTimeout(submit, 250);

                                        return;
                                    }

                                    const data = this._signupData ?? {};

                                    $wire.completeEmbeddedSignup(
                                        code,
                                        data.waba_id ?? data.messaging_account_ids?.[0] ?? '',
                                        data.phone_number_id ?? '',
                                        data.business_name ?? null,
                                        this._signupEvent ?? null,
                                    );
                                };

                                submit();
                            }, {
                                config_id: @js($settings['config_id']),
                                response_type: 'code',
                                override_default_response_type: true,
                                extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding', sessionInfoVersion: '3' },
                            });
                        },
                    }"
                    x-on:message.window="onMetaMessage($event)"
                >
                    <x-filament::badge color="success" icon="heroicon-m-check-circle">{{ __('Ready to connect') }}</x-filament::badge>
                    <x-filament::button x-on:click="launch()" x-bind:disabled="! ready" icon="heroicon-m-chat-bubble-left-right">
                        {{ __('Connect via WhatsApp Business App') }}
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>

        @if ($businessAppChannels->isNotEmpty())
            <x-filament::section
                class="zz-connect-wa-card"
                icon="heroicon-o-arrow-path"
                :heading="\App\Support\InfoTip::heading(__('Connected numbers'), __('Meta gives 24 hours after connecting to ask for the contacts and the chat history, and accepts each only once.'))"
                compact
            >
                <div class="space-y-3">
                    @foreach ($businessAppChannels as $channel)
                        @php
                            $sync = $channel->businessAppSync();
                            $pending = $channel->pendingBusinessAppSyncSteps();
                            $expired = $channel->businessAppSyncExpired();
                            $contactsPending = in_array('smb_app_state_sync', $pending, true);
                            [$historyColor, $historyLabel] = match (true) {
                                filled($sync['history_declined_at'] ?? null) => ['gray', __('History sharing is off on the phone')],
                                in_array('history', $pending, true) => ['warning', __('History not requested')],
                                is_numeric($sync['history_progress'] ?? null) => ['success', __('History :percent% received', ['percent' => $sync['history_progress']])],
                                default => ['success', __('History requested')],
                            };
                        @endphp
                        <div class="zz-connect-wa-number" wire:key="business-app-{{ $channel->getKey() }}">
                            <span class="text-sm font-medium">{{ collect([$channel->display_name, $sync['display_phone_number'] ?? null])->filter()->implode(' · ') }}</span>
                            <x-filament::badge :color="$contactsPending ? 'warning' : 'success'">
                                {{ $contactsPending ? __('Contacts not requested') : __('Contacts requested') }}
                            </x-filament::badge>
                            <x-filament::badge :color="$historyColor">{{ $historyLabel }}</x-filament::badge>
                            @if ($pending !== [] && ! $expired)
                                <x-filament::button size="sm" color="warning" icon="heroicon-m-arrow-path" wire:click="requestSync({{ $channel->getKey() }})" wire:loading.attr="disabled">
                                    {{ __('Request sync') }}
                                </x-filament::button>
                            @endif
                        </div>
                        @if ($expired)
                            <x-filament::callout
                                color="danger"
                                icon="heroicon-o-clock"
                                :heading="__('The 24 hours to sync have passed')"
                                :description="__('Disconnect the number in the WhatsApp Business app (Settings → Account → Business Platform), then connect it again.')"
                            />
                        @endif
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
