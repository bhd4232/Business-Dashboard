{{-- Under the sign-in card (ResellerPanelProvider): the same offer as on the dashboard, for a reseller who has not signed in yet. --}}
<p class="rp-auth-foot" data-pwa-group hidden>
    {{ __('Use this portal as an app on your phone') }}
    @include('filament.reseller.pwa.tips')
    <x-filament::link tag="button" type="button" icon="heroicon-m-arrow-down-tray" data-pwa-install hidden>{{ __('Install app') }}</x-filament::link>
</p>
