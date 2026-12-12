<x-filament-panels::page>
    @php
        $setOn = (bool) ($settings['enabled'] ?? false);
        $setHasToken = (bool) ($settings['has_api_token'] ?? false);
    @endphp

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-server-stack"
            :eyebrow="__('Settings · Deployment')"
            :title="__('Deployment Settings')"
            :description="__('The connection that powers App Versions: the Coolify address, an API token and this application’s UUID. The token is stored encrypted, and a rollback changes code only — never the database.')"
            :chips="[
                ['label' => $setOn ? __('Rollback enabled') : __('Rollback off'), 'tone' => $setOn ? 'ok' : 'warn'],
                ['label' => $setHasToken ? __('API token stored') : __('API token missing'), 'tone' => $setHasToken ? 'ok' : 'warn'],
            ]"
        />

        <form wire:submit="save" id="coolify-settings-form" class="zz-set-form">
            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Coolify connection'), __('This app is self-hosted on Coolify. These credentials let the dashboard ask Coolify for recent deployments and queue a rollback — they never touch anything else on your VPS.'))"
                class="zz-set-section"
            >
                <div style="display: grid; gap: 1rem; max-width: 640px;">
                    <label style="display: flex; align-items: center; gap: .6rem; font-size: .875rem; font-weight: 600;">
                        <input type="checkbox" wire:model="settings.enabled" style="width: 1.1rem; height: 1.1rem;">
                        {{ __('Enable app-version rollback') }}
                    </label>
                    <p style="font-size: .72rem; color: var(--ol-muted); margin-top: -.6rem;">{{ __('Turn this on once every field below is filled in, saved, and Test Connection succeeds.') }}</p>

                    <div>
                        <label style="display:flex; align-items:center; gap:.35rem; font-size: .8rem; font-weight: 600; margin-bottom: .3rem;">
                            {{ __('Coolify Instance URL') }}
                            <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" tooltip="The URL you use to open the Coolify dashboard itself, e.g. https://coolify.yourdomain.com — no trailing slash or /api/v1 needed, that part is added automatically." size="xs" color="gray" />
                        </label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="settings.base_url" placeholder="https://coolify.yourdomain.com" />
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:flex; align-items:center; gap:.35rem; font-size: .8rem; font-weight: 600; margin-bottom: .3rem;">
                            {{ __('API Token') }} {{ $setHasToken ? __('(already saved — leave blank to keep it)') : '' }}
                            <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" tooltip="{{ __('Coolify dashboard → your profile (top right) → Keys & Tokens → API tokens → Create New Token. It only needs the \'deploy\' permission.') }}" size="xs" color="gray" />
                        </label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="password" wire:model="settings.api_token" placeholder="{{ $setHasToken ? '••••••••' : '' }}" />
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label style="display:flex; align-items:center; gap:.35rem; font-size: .8rem; font-weight: 600; margin-bottom: .3rem;">
                            {{ __('Application UUID') }}
                            <x-filament::icon-button icon="heroicon-o-information-circle" label="{{ __('Where to find this') }}" tooltip="Coolify dashboard → open this app's resource → the UUID is in the page's URL (…/project/…/application/{this-part}) and also shown on its Configuration tab." size="xs" color="gray" />
                        </label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" wire:model="settings.application_uuid" placeholder="e.g. jc0k48s" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
            </x-filament::section>

            <div class="zz-set-savebar">
                <span class="zz-set-savebar-note">
                    <x-filament::icon icon="heroicon-o-lock-closed" class="h-4 w-4" />
                    {{ __('The token is stored encrypted; Test Connection checks it without changing the live app.') }}
                </span>
                <div class="zz-set-savebar-actions">
                    <x-filament::button type="button" color="gray" icon="heroicon-m-signal" wire:click="testConnection">
                        {{ __('Test Connection') }}
                    </x-filament::button>
                    <x-filament::button type="submit" icon="heroicon-m-check">
                        {{ __('Save settings') }}
                    </x-filament::button>
                </div>
            </div>
        </form>
    </div>
</x-filament-panels::page>
