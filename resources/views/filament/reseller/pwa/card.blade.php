{{--
    "Use this portal as an app on your phone", on the dashboard (owner request 2026-12-17). The steps are in the ⓘ, the
    one that fits this phone; the Install button only shows where the browser can install the app right away. Hidden
    once by the reseller (kept in this browser), and never shown inside the installed app (resources/views/reseller/partials/pwa-script.blade.php).
--}}
<div data-pwa-card hidden class="mb-4">
    <x-filament::section compact icon="heroicon-o-device-phone-mobile" icon-color="primary" :has-content-el="false">
        <x-slot name="heading">
            {{ __('Use this portal as an app on your phone') }}
            @include('filament.reseller.pwa.tips')
        </x-slot>

        <x-slot name="afterHeader">
            <div class="flex items-center gap-2">
                <x-filament::button type="button" size="sm" icon="heroicon-m-arrow-down-tray" data-pwa-install hidden>
                    {{ __('Install app') }}
                </x-filament::button>
                <x-filament::icon-button type="button" icon="heroicon-m-x-mark" color="gray" size="sm" :label="__('Hide')" data-pwa-dismiss />
            </div>
        </x-slot>
    </x-filament::section>
</div>
