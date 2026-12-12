<x-filament-panels::page>
    @php
        $setSettings = app(\App\Services\StorageSettingsService::class);
        $setEnabled = $setSettings->enabled();
    @endphp

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-cloud-arrow-up"
            :title="__('Cloud Storage (Cloudflare R2)')"
            :description="__('One centrally managed R2 connection with company-isolated public and private object paths. Credentials are infrastructure-wide; company isolation is enforced by immutable object prefixes.')"
            :chips="[
                ['label' => $setEnabled ? __('R2 uploads active') : __('R2 uploads off'), 'tone' => $setEnabled ? 'ok' : 'warn'],
                ['label' => $this->hasStoredSecretAccessKey() ? __('Secret key stored') : __('Secret key missing'), 'tone' => $this->hasStoredSecretAccessKey() ? 'ok' : 'warn'],
            ]"
        />

        <div class="zz-set-body has-rail">
            <x-settings.jump :items="[
                ['href' => '#zz-cs-connection', 'label' => __('Global connection')],
                ['href' => '#zz-cs-public', 'label' => __('Public media')],
                ['href' => '#zz-cs-private', 'label' => __('Private files')],
                ['href' => '#zz-cs-isolation', 'label' => __('Company isolation')],
            ]" />

            <div class="zz-set-main">
                <form wire:submit="save" id="cloud-storage-settings-form" class="zz-set-form">
                    {{ $this->form }}

                    <div class="zz-set-savebar">
                        <span class="zz-set-savebar-note">
                            <x-filament::icon icon="heroicon-o-lock-closed" class="h-4 w-4" />
                            {{ __('Tests stage the current draft without switching R2 on. Save only after the bucket tests pass.') }}
                        </span>
                        <div class="zz-set-savebar-actions">
                            <x-filament::button
                                type="button"
                                color="gray"
                                icon="heroicon-m-signal"
                                wire:click="testPublicConnection"
                                wire:loading.attr="disabled"
                                tooltip="{{ __('Saves the current draft, then tests it without enabling R2.') }}"
                            >
                                {{ __('Test public bucket') }}
                            </x-filament::button>
                            <x-filament::button
                                type="button"
                                color="gray"
                                icon="heroicon-m-lock-closed"
                                wire:click="testPrivateConnection"
                                wire:loading.attr="disabled"
                                tooltip="{{ __('Saves the current draft, then tests it without changing the R2 enable switch.') }}"
                            >
                                {{ __('Test private bucket') }}
                            </x-filament::button>
                            <x-filament::button type="submit" icon="heroicon-m-check" wire:loading.attr="disabled">
                                {{ __('Save settings') }}
                            </x-filament::button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-filament-panels::page>
