{{-- Pairing code and steps for the browser extension. Shown in a dedicated modal, so the steps are visible. --}}
<div class="space-y-4 text-sm">
    <div class="rounded-xl border border-gray-200 dark:border-white/10 p-5 text-center">
        <div class="text-xs uppercase tracking-wide text-gray-500">{{ __('Pairing code') }}</div>
        <div class="mt-2 text-4xl font-black tracking-[0.35em]">{{ $pairing['code'] }}</div>
        <div class="mt-2 text-xs text-gray-500">{{ __('Valid until :time', ['time' => \App\Support\LocalTime::time($pairing['expires_at'])]) }}</div>
    </div>

    <div>
        <div class="font-semibold">{{ __('Server') }}</div>
        <code class="mt-1 block rounded-lg bg-gray-100 px-3 py-2 text-xs break-all dark:bg-white/5">{{ $server }}</code>
    </div>

    <x-filament::button tag="a" :href="route('admin.supplier-import.extension')" target="_blank" rel="noopener" icon="heroicon-o-arrow-down-tray" color="gray" class="w-full">
        {{ __('Download extension (.zip)') }}
    </x-filament::button>

    <ol class="list-decimal space-y-2 pl-5">
        <li>{{ __('Install the Alibaba / 1688 extension in Chrome, Edge or Firefox.') }}</li>
        <li>{{ __('Open the extension, paste this server address and the six-digit code, then press Pair.') }}</li>
        <li>{{ __('Open a product page on Alibaba or 1688 and press Capture this page.') }}</li>
        <li>{{ __('Come back here; the capture appears in the list for review.') }}</li>
    </ol>

    <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
        {{ __('The code works once and expires in 10 minutes. The extension only reads the page you open; nothing is scraped on the server.') }}
    </p>
</div>
