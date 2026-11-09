{{-- Under the sign-in card (ResellerPanelProvider). --}}
@if (filament()->hasRegistration())
    <p class="rp-auth-foot">{{ __('Want to be a reseller?') }} <a href="{{ filament()->getRegistrationUrl() }}" class="rp-link">{{ __('Become a reseller') }}</a></p>
@endif
