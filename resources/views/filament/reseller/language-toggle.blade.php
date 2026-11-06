{{-- Bangla / English switch in the portal's top bar, on every signed-in page (ResellerPanelProvider::languageToggle(); SetResellerPortalLocale keeps the choice). --}}
@php($current = app()->getLocale())
<div class="inline-flex h-9 overflow-hidden rounded-lg bg-white text-xs font-semibold ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10" role="group" aria-label="{{ __('Language') }}" data-reseller-language-toggle>
    @foreach (['bn' => ['BN', __('Language name: Bangla', [], 'bn')], 'en' => ['EN', __('Language name: English', [], 'en')]] as $code => [$short, $name])
        <a
            href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
            lang="{{ $code }}"
            hreflang="{{ $code }}"
            title="{{ $name }}"
            aria-label="{{ $name }}"
            @if ($current === $code) aria-current="true" @endif
            @class([
                'flex min-w-9 items-center justify-center px-2.5',
                'bg-primary-600 text-white' => $current === $code,
                'text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/10' => $current !== $code,
            ])
        >{{ $short }}</a>
    @endforeach
</div>
