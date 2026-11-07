{{-- Bangla / English switch on the portal's sign-in, application and password pages (SetResellerPortalLocale keeps the choice). --}}
@php($current = app()->getLocale())
<div class="flex justify-end" data-reseller-language-switch>
    <span class="inline-flex overflow-hidden rounded-xl bg-white text-sm font-semibold ring-1 ring-gray-300 dark:bg-white/5 dark:ring-white/20" role="group" aria-label="{{ __('Language') }}">
        @foreach (['bn' => __('Language name: Bangla', [], 'bn'), 'en' => __('Language name: English', [], 'en')] as $code => $name)
            <a href="?lang={{ $code }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($current === $code) aria-current="true" @endif
                class="px-3.5 py-1.5 {{ $current === $code ? 'bg-primary-50 text-primary-700 dark:bg-primary-500/15 dark:text-primary-300' : 'text-gray-600 dark:text-gray-300' }}">{{ $name }}</a>
        @endforeach
    </span>
</div>
