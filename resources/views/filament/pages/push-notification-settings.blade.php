<x-filament-panels::page>
    @php
        $setOn = (bool) ($settings['enabled'] ?? false);
        $setHasVapid = (bool) ($settings['has_vapid_key'] ?? false);
        $setHasService = (bool) ($settings['has_service_account'] ?? false);

        // Each field's exact spot inside Firebase Console, shown as a hover
        // tooltip via an info icon next to its label -- the section-level
        // description above only gets the owner to the right page, this
        // gets them to the right field once they're there.
        $fieldPaths = [
            'api_key' => 'Firebase Console → ⚙ Project settings → General tab → Your apps → Web app (</>). If no Web app is listed yet, click "Add app" and choose Web first. In the "SDK setup and configuration" config snippet, copy the apiKey value.',
            'auth_domain' => 'Same Web app config snippet as API Key (Project settings → General → Your apps → Web app) → copy the authDomain value (looks like your-project.firebaseapp.com).',
            'project_id' => 'Same Web app config snippet (Project settings → General → Your apps → Web app) → copy the projectId value.',
            'storage_bucket' => 'Same Web app config snippet (Project settings → General → Your apps → Web app) → copy the storageBucket value.',
            'messaging_sender_id' => 'Same Web app config snippet (Project settings → General → Your apps → Web app) → copy the messagingSenderId value.',
            'app_id' => 'Same Web app config snippet (Project settings → General → Your apps → Web app) → copy the appId value.',
            'vapid_key' => 'Firebase Console → ⚙ Project settings → Cloud Messaging tab → scroll to "Web configuration" → "Web Push certificates" → click "Generate key pair" (or copy the existing one if already generated). Paste that key here.',
            'service_account_json' => 'Firebase Console → ⚙ Project settings → Service accounts tab → "Generate new private key" button → confirm → a .json file downloads to your computer. Open that file in any text editor, select all, copy, and paste the entire content here.',
        ];
    @endphp

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-bell-alert"
            :eyebrow="__('Settings · Notifications')"
            :title="__('Push Notification Settings')"
            :description="__('One Firebase project powers both the Android app and desktop browser push notifications. Create it free at console.firebase.google.com, then paste its values below.')"
            :chips="[
                ['label' => $setOn ? __('Push enabled') : __('Push off'), 'tone' => $setOn ? 'ok' : 'warn'],
                ['label' => $setHasVapid ? __('VAPID key stored') : __('VAPID key missing'), 'tone' => $setHasVapid ? 'ok' : 'warn'],
                ['label' => $setHasService ? __('Service account stored') : __('Service account missing'), 'tone' => $setHasService ? 'ok' : 'warn'],
            ]"
        />

        <form wire:submit="save" id="push-notification-settings-form" class="zz-set-form">
            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Firebase Project'), __('One Firebase project powers both the Android app and desktop browser push notifications. Create it free at console.firebase.google.com, then paste its values below.'))"
                class="zz-set-section"
            >
                <div style="display: grid; gap: 1rem; max-width: 640px;">
                    <label style="display: flex; align-items: center; gap: .6rem; font-size: .875rem; font-weight: 600;">
                        <input type="checkbox" wire:model="settings.enabled" style="width: 1.1rem; height: 1.1rem;">
                        {{ __('Enable push notifications') }}
                    </label>
                    <p style="font-size: .72rem; color: var(--ol-muted); margin-top: -.6rem;">{{ __('Turn this on once every field below is filled in and saved.') }}</p>
                </div>
            </x-filament::section>

            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Web SDK Configuration'), __('Firebase Console → Project settings → General → Your apps → Web app.'))"
                class="zz-set-section"
            >
                <div class="zz-set-grid-2">
                    @foreach ([
                        'api_key' => [__('API Key'), null],
                        'auth_domain' => [__('Auth Domain'), 'your-project.firebaseapp.com'],
                        'project_id' => [__('Project ID'), null],
                        'storage_bucket' => [__('Storage Bucket'), null],
                        'messaging_sender_id' => [__('Messaging Sender ID'), null],
                        'app_id' => [__('App ID'), null],
                    ] as $field => [$label, $placeholder])
                        <div>
                            <label style="display:flex; align-items:center; gap:.35rem; font-size:.8rem; font-weight:600; margin-bottom:.3rem;">
                                {{ $label }}
                                <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" :tooltip="$fieldPaths[$field]" size="xs" color="gray" />
                            </label>
                            <x-filament::input.wrapper>
                                <x-filament::input type="text" wire:model="settings.{{ $field }}" :placeholder="$placeholder" />
                            </x-filament::input.wrapper>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Web Push Certificate'), __('Firebase Console → Project settings → Cloud Messaging → Web configuration → Generate key pair.'))"
                class="zz-set-section"
            >
                <div style="max-width: 640px;">
                    <label style="display:flex; align-items:center; gap:.35rem; font-size:.8rem; font-weight:600; margin-bottom:.3rem;">
                        {{ __('VAPID Key') }} {{ $setHasVapid ? __('(already saved — leave blank to keep it)') : '' }}
                        <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" :tooltip="$fieldPaths['vapid_key']" size="xs" color="gray" />
                    </label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="password" wire:model="settings.vapid_key" placeholder="{{ $setHasVapid ? '••••••••' : '' }}" />
                    </x-filament::input.wrapper>
                </div>
            </x-filament::section>

            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Server Credentials'), __('Firebase Console → Project settings → Service accounts → Generate new private key. Paste the full downloaded JSON file content below.'))"
                class="zz-set-section"
            >
                <div style="max-width: 900px;">
                    <label style="display:flex; align-items:center; gap:.35rem; font-size:.8rem; font-weight:600; margin-bottom:.3rem;">
                        {{ __('Service Account JSON') }} {{ $setHasService ? __('(already saved — leave blank to keep it)') : '' }}
                        <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" :tooltip="$fieldPaths['service_account_json']" size="xs" color="gray" />
                    </label>
                    <x-filament::input.wrapper>
                        <textarea wire:model="settings.service_account_json" rows="8"
                            placeholder="{{ $setHasService ? __('{ ... already saved, paste a new file only to replace it ... }') : '{ \"type\": \"service_account\", ... }' }}"
                            style="width: 100%; border: none; background: transparent; outline: none; padding: .5rem .75rem; font-family: ui-monospace, monospace; font-size: .78rem; color: inherit; resize: vertical;"></textarea>
                    </x-filament::input.wrapper>
                    <p style="font-size: .72rem; color: var(--ol-muted); margin-top: .3rem;">{{ __('Highly sensitive — stored encrypted and never shown again after saving.') }}</p>
                </div>
            </x-filament::section>

            <div class="zz-set-savebar">
                <span class="zz-set-savebar-note">
                    <x-filament::icon icon="heroicon-o-bell-alert" class="h-4 w-4" />
                    {{ __('Both the web app and the server key are needed before any push can be sent.') }}
                </span>
                <div class="zz-set-savebar-actions">
                    <x-filament::button type="submit" icon="heroicon-m-check">{{ __('Save settings') }}</x-filament::button>
                </div>
            </div>
        </form>
    </div>
</x-filament-panels::page>
