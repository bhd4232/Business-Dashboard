{{-- Bangla / English switch in the portal's top bar, on every signed-in page (ResellerPanelProvider::languageToggle(); SetResellerPortalLocale keeps the choice). --}}
@php($current = app()->getLocale())
<div class="rp-tg" role="group" aria-label="{{ __('Language') }}" data-reseller-language-toggle>
    @foreach (['bn' => ['BN', __('Language name: Bangla', [], 'bn')], 'en' => ['EN', __('Language name: English', [], 'en')]] as $code => [$short, $name])
        <a
            href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
            lang="{{ $code }}"
            hreflang="{{ $code }}"
            title="{{ $name }}"
            aria-label="{{ $name }}"
            @if ($current === $code) aria-current="true" @endif
            @class([
                'on' => $current === $code,
            ])
        >{{ $short }}</a>
    @endforeach
</div>
