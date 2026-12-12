@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

{{--
    About us, Privacy policy and Contact us of a reseller's own store (owner request 2026-12-10). Only the reseller's
    own details are drawn here, never the company's. $details holds the reseller's company details (the empty ones are
    left out), $paragraphs the text of the page.
--}}
@php
    $homeUrl = \App\Support\StorefrontUrl::route('show', [], null);
    $rows = array_filter([
        __('Company') => $details['company'],
        __('Address') => $details['address'],
        __('Phone') => $details['phone'],
        __('Email') => $details['email'],
        __('Trade licence no.') => $details['license'],
    ], fn (string $value): bool => $value !== '');
@endphp

@section('content')
    <nav class="mx-auto w-full max-w-4xl px-4 pt-4 text-xs text-gray-500 sm:px-5 lg:px-6 dark:text-gray-400" aria-label="{{ __('Breadcrumb') }}">
        <a class="hover:text-gray-900 dark:hover:text-white" href="{{ $homeUrl }}">{{ __('Home') }}</a>
        <span class="mx-2">/</span>
        <span class="text-gray-900 dark:text-white">{{ $pageTitle }}</span>
    </nav>

    <article class="mx-auto w-full max-w-4xl px-4 py-6 sm:px-5 lg:px-6" data-reseller-page="{{ $kind }}">
        <p class="text-xs font-semibold uppercase tracking-wider text-[var(--storefront-brand)]">{{ $details['store'] }}</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{{ $pageTitle }}</h1>

        <div class="storefront-richtext mt-6 text-[15px] leading-7 text-gray-700 dark:text-gray-200">
            @foreach ($paragraphs as $paragraph)
                <p>{!! nl2br(e($paragraph)) !!}</p>
            @endforeach
        </div>

        @if ($rows !== [])
            <section class="mt-8 rounded-lg border border-gray-200 bg-gray-50 px-5 py-5 dark:border-white/10 dark:bg-white/5" aria-label="{{ __('Company details') }}">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Company details') }}</h2>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                    @foreach ($rows as $label => $value)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="text-gray-900 dark:text-gray-100">{!! nl2br(e($value)) !!}</dd>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($kind === \App\Support\ResellerStorePages::CONTACT && ($details['whatsapp'] !== '' || $details['facebook'] !== ''))
            <div class="mt-6 flex flex-wrap gap-3">
                @if ($details['whatsapp'] !== '')
                    <a class="inline-flex rounded-lg bg-[var(--storefront-brand)] px-5 py-2.5 text-sm font-medium text-[var(--storefront-brand-contrast)]" href="https://wa.me/{{ $details['whatsapp'] }}" target="_blank" rel="noopener noreferrer">{{ __('Chat on WhatsApp') }}</a>
                @endif
                @if ($details['facebook'] !== '')
                    <a class="inline-flex rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-800 dark:border-white/20 dark:text-gray-100" href="{{ $details['facebook'] }}" target="_blank" rel="noopener noreferrer">{{ __('Facebook') }}</a>
                @endif
            </div>
        @endif
    </article>
@endsection
