<x-filament-panels::page>
    <div @if ($this->shouldPoll()) wire:poll.4s="refreshStatuses" @endif class="zz-wa-web">
        <div class="zz-wa-callout is-warning">
            <x-filament::icon icon="heroicon-o-shield-exclamation" class="zz-wa-callout-icon" />
            <div>
                <strong>{{ __('Unofficial WhatsApp connection') }}</strong>
                <p>{{ __('A number is read-only until you turn replies on for it below. WhatsApp Web is not an official Meta API: the number can be restricted or banned, so use it at your own risk.') }}</p>
            </div>
        </div>

        <x-filament::section compact class="zz-wa-how-card" :heading="__('How linking works')">
            <div class="zz-wa-how">
                <div class="zz-wa-how-item">
                    <x-filament::icon icon="heroicon-o-qr-code" />
                    <span>{{ __('Link by QR') }}</span>
                    <x-info-tip :text="__('Scan the QR code with the WhatsApp Business app (Settings → Linked devices → Link a device), exactly like WhatsApp Web.')" />
                </div>
                <div class="zz-wa-how-item">
                    <x-filament::icon icon="heroicon-o-archive-box-arrow-down" />
                    <span>{{ __('Archive to Inbox') }}</span>
                    <x-info-tip :text="__('Every 1:1 chat the phone shares - full history and every new message - is saved into the ERP Inbox, with photos, voice notes and documents.')" />
                </div>
                <div class="zz-wa-how-item">
                    <x-filament::icon icon="heroicon-o-users" />
                    <span>{{ __('Contacts linked') }}</span>
                    <x-info-tip :text="__('Every contact is saved as a WhatsApp contact and linked to the matching customer or lead by phone number.')" />
                </div>
                <div class="zz-wa-how-item">
                    <x-filament::icon icon="heroicon-o-lock-closed" />
                    <span>{{ __('Archive stays') }}</span>
                    <x-info-tip :text="__('The archive belongs to the ERP: logging out, deleting the channel or the number being banned never deletes saved chats or customer info. ‘Delete for everyone’ only marks a message as deleted.')" />
                </div>
            </div>
        </x-filament::section>

        <x-filament::section compact class="zz-wa-bridge-card" :heading="\App\Support\InfoTip::heading(__('Bridge connection'), __('The WhatsApp Web bridge is a small separate service (whatsapp-bridge folder) that keeps the linked device online.'))">
            <div class="zz-wa-form">
                <div class="zz-wa-field">
                    <label>{{ __('Bridge URL') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="url" wire:model="settings.bridge_url" placeholder="https://wa-bridge.example.com" />
                    </x-filament::input.wrapper>
                    @error('settings.bridge_url') <p class="zz-wa-error">{{ $message }}</p> @enderror
                </div>

                <div class="zz-wa-field">
                    <div class="zz-wa-label">
                        <label>{{ __('Bridge API key') }} {{ ($settings['has_api_key'] ?? false) ? __('(already saved - leave blank to keep it)') : '' }}</label>
                        <x-info-tip :text="__('Same value as BRIDGE_API_KEY on the bridge. Stored encrypted per company.')" />
                    </div>
                    <x-filament::input.wrapper>
                        <x-filament::input type="password" wire:model="settings.api_key" placeholder="{{ ($settings['has_api_key'] ?? false) ? '••••••••' : '' }}" />
                    </x-filament::input.wrapper>
                    @error('settings.api_key') <p class="zz-wa-error">{{ $message }}</p> @enderror
                </div>

                <div class="zz-wa-actions">
                    <x-filament::button wire:click="saveSettings" icon="heroicon-m-check">{{ __('Save settings') }}</x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section compact class="zz-wa-link-card" :heading="\App\Support\InfoTip::heading(__('Link a WhatsApp number'), __('Start a bridge session, then scan the QR code with the WhatsApp Business app. Nothing is sent from the ERP until you turn replies on for the number.'))">
            @if (! ($settings['ready'] ?? false))
                <div class="zz-wa-notice">
                    <x-info-tip :text="__('Save the bridge URL and API key above first.')" />
                    <span>{{ __('Bridge not configured yet') }}</span>
                </div>
            @else
                <div class="zz-wa-link">
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="deviceName" :placeholder="__('Name, e.g. Sales WhatsApp')" />
                    </x-filament::input.wrapper>
                    @error('deviceName') <p class="zz-wa-error">{{ $message }}</p> @enderror
                    <x-filament::button wire:click="linkDevice" icon="heroicon-m-qr-code">{{ __('Show QR code') }}</x-filament::button>
                </div>
            @endif
        </x-filament::section>

        @foreach ($this->channels() as $channel)
            @php
                $state = $live[$channel->getKey()] ?? null;
                $status = $state['status'] ?? $channel->web_status ?? 'pending';
                $label = \App\Support\Lang::map(\App\Models\ConversationChannel::WEB_STATUSES)[$status] ?? \Illuminate\Support\Str::headline($status);
                $color = match ($status) {
                    'connected' => 'success',
                    'qr', 'starting', 'connecting', 'reconnecting', 'pending' => 'warning',
                    default => 'danger',
                };
            @endphp

            <x-filament::section compact wire:key="web-channel-{{ $channel->getKey() }}" class="zz-wa-channel-card">
                <x-slot name="heading">
                    <span class="zz-wa-channel-heading">{{ $channel->display_name }}</span>
                </x-slot>

                <div class="zz-wa-channel">
                    <div class="zz-wa-channel-top">
                        <x-filament::badge :color="$color">{{ __($label) }}</x-filament::badge>
                        <span class="zz-wa-phone">{{ $channel->web_phone ? '+'.$channel->web_phone : '—' }}</span>
                    </div>

                    <dl class="zz-wa-facts">
                        <div><dt>{{ __('Chats saved') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($channel->conversations_count) }}</dd></div>
                        <div><dt>{{ __('Messages saved') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($this->messageCount($channel)) }}</dd></div>
                        <div><dt>{{ __('Contacts saved') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($this->contactCount($channel)) }}</dd></div>
                        <div>
                            <dt>{{ __('History sync') }}</dt>
                            <dd>
                                @if ($channel->web_history_synced_at)
                                    {{ __('Complete') }} <small>{{ $channel->web_history_synced_at->diffForHumans() }}</small>
                                @elseif (isset($state['history_progress']))
                                    {{ (int) $state['history_progress'] }}%
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    </dl>

                    @if ($channel->web_connected_at)
                        <p class="zz-wa-muted">{{ __('Last connected') }}: {{ $channel->web_connected_at->diffForHumans() }}</p>
                    @endif

                    @if ($status !== 'connected' && filled($state['last_error'] ?? null))
                        <p class="zz-wa-state-note">{{ __('Last error') }}: <strong>{{ $state['last_error'] }}</strong>@if (filled($state['last_error_code'] ?? null)) ({{ $state['last_error_code'] }})@endif</p>
                    @endif

                    @if (in_array($status, ['logged_out', 'banned', 'replaced', 'error', 'qr_expired'], true))
                        <p class="zz-wa-state-note">{{ __('Not syncing right now. Everything already saved stays in the ERP. Scan a new QR code to resume.') }}</p>
                    @endif

                    <div class="zz-wa-channel-top">
                        <span>{{ __('Replies from the ERP') }}
                            <x-info-tip :text="__('Staff replies from the Inbox and, if you turn it on, the AI auto-reply. Only customers who wrote first, within 24 hours of their message. The bridge sends one message at a time with pauses, and stops on its own if WhatsApp warns or restricts the number.')" />
                        </span>
                        @if (! $channel->web_send_enabled)
                            <x-filament::badge color="gray">{{ __('Off') }}</x-filament::badge>
                        @elseif ($channel->web_send_paused_at)
                            <x-filament::badge color="danger">{{ __('Paused') }}</x-filament::badge>
                        @else
                            <x-filament::badge color="success">{{ __('On') }}</x-filament::badge>
                        @endif
                        @if ($channel->web_send_enabled)
                            <x-filament::badge :color="$channel->web_ai_enabled ? 'success' : 'gray'">{{ $channel->web_ai_enabled ? __('AI auto-reply on') : __('AI auto-reply off') }}</x-filament::badge>
                        @endif
                    </div>

                    @if ($channel->web_send_enabled && $channel->web_send_paused_at)
                        <x-filament::callout color="danger" icon="heroicon-o-pause-circle"
                            :heading="__('Sending is paused: :reason', ['reason' => app(\App\Services\WhatsAppWeb\WhatsAppWebSendPolicy::class)->reason($channel->web_send_pause_reason)])" />
                    @endif

                    @if ($channel->web_send_enabled)
                        @php($limits = $channel->webSendLimits())
                        <p class="zz-wa-muted">
                            {{ __('At least :gap seconds apart, :hour an hour, :day a day.', ['gap' => \App\Support\BanglaDigits::numberFormat($limits['gap_seconds']), 'hour' => \App\Support\BanglaDigits::numberFormat($limits['per_hour']), 'day' => \App\Support\BanglaDigits::numberFormat($limits['per_day'])]) }}
                            @if (isset($state['sending']))
                                {{ __('Waiting: :queued. Sent in the last hour: :sent.', ['queued' => \App\Support\BanglaDigits::numberFormat((int) $state['sending']['queued']), 'sent' => \App\Support\BanglaDigits::numberFormat((int) $state['sending']['sent_last_hour'])]) }}
                            @endif
                        </p>
                    @endif

                    <div class="zz-wa-channel-actions">
                        @if (! $channel->web_send_enabled)
                            {{ ($this->enableRepliesAction)(['channel' => $channel->getKey()]) }}
                        @else
                            @if ($channel->web_send_paused_at && $status === 'connected')
                                {{ ($this->resumeSendingAction)(['channel' => $channel->getKey()]) }}
                            @endif
                            @if ($channel->web_ai_enabled)
                                {{ ($this->disableAiAction)(['channel' => $channel->getKey()]) }}
                            @else
                                {{ ($this->enableAiAction)(['channel' => $channel->getKey()]) }}
                            @endif
                            {{ ($this->sendLimitsAction)(['channel' => $channel->getKey()]) }}
                            {{ ($this->disableRepliesAction)(['channel' => $channel->getKey()]) }}
                        @endif
                    </div>

                    <div class="zz-wa-channel-actions">
                        @if ($status !== 'connected')
                            <x-filament::button size="sm" wire:click="connect({{ $channel->getKey() }})" icon="heroicon-m-qr-code">{{ __('Show QR code') }}</x-filament::button>
                        @endif
                        <x-filament::button size="sm" color="gray" wire:click="refreshNames({{ $channel->getKey() }})" icon="heroicon-m-identification">{{ __('Fill missing names') }}</x-filament::button>
                        @if (in_array($status, ['connected', 'qr', 'connecting', 'reconnecting'], true))
                            <x-filament::button size="sm" color="danger" outlined
                                wire:click="logout({{ $channel->getKey() }})"
                                wire:confirm="{{ __('Unlink this device from WhatsApp? Saved chats and contacts stay in the ERP.') }}"
                                icon="heroicon-m-arrow-right-start-on-rectangle">{{ __('Log out') }}</x-filament::button>
                        @endif
                    </div>

                    @if ($status === 'qr' && filled($state['qr'] ?? null))
                        <div class="zz-wa-qr">
                            <img src="{{ $state['qr'] }}" alt="{{ __('WhatsApp QR code') }}" width="220" height="220">
                            <div>
                                <strong>{{ __('Scan this QR code') }}</strong>
                                <x-info-tip :text="__('Open WhatsApp Business → Settings → Linked devices → Link a device, then scan.')" />
                            </div>
                        </div>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
