<x-filament-panels::page>
    @if ($storeUrl = $this->storeUrl())
        @php
            $storeQr = $this->storeQrCode();
            $storeSetUp = $this->storeIsSetUp();
        @endphp
        <x-filament::section data-store-link>
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <x-filament::badge color="success" size="sm">{{ __('Live') }}</x-filament::badge>
                    <span class="text-gray-500 dark:text-gray-400">{{ __('Your store is live at:') }}</span>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0 space-y-2">
                        <div class="break-all font-semibold">{{ preg_replace('#^https?://#', '', $storeUrl) }}</div>
                        @if ($storeSetUp)
                            <x-filament::button
                                size="sm"
                                color="gray"
                                icon="heroicon-m-clipboard-document"
                                x-on:click="{{ \App\Support\ClipboardCopy::alpineHandler($storeUrl, __('Copied to clipboard')) }}"
                            >
                                {{ __('Copy') }}
                            </x-filament::button>
                        @else
                            {{-- The minimum store setup is not done: the button only warns (owner request 2026-12-10). --}}
                            <x-filament::button size="sm" color="gray" icon="heroicon-m-clipboard-document" wire:click="warnStoreNotSetUp" data-store-not-set-up>
                                {{ __('Copy') }}
                            </x-filament::button>
                        @endif
                    </div>
                    @if ($storeQr && $storeSetUp)
                        <div class="shrink-0 text-center">
                            <img src="{{ $storeQr }}" alt="{{ __('QR code of your store link') }}" class="h-24 w-24 rounded-xl bg-white p-1.5 ring-1 ring-gray-950/10" width="96" height="96">
                        </div>
                    @endif
                </div>
                @if ($storeSetUp)
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Scan to open your store') }}</p>
                @endif
            </div>
        </x-filament::section>
    @endif

    @if ($subdomain = $this->subdomainStatus())
        <x-filament::section>
            @if ($subdomain['live'])
                <div class="text-sm font-medium text-success-600 dark:text-success-400">
                    {{ __('Your store address :host is live.', ['host' => $subdomain['host']]) }}
                </div>
            @else
                <div
                    wire:poll.15s="checkSubdomain"
                    x-data="{
                        readyAt: new Date(@js($subdomain['ready_at'])).getTime(),
                        left: 0,
                        tick() { this.left = Math.max(0, Math.floor((this.readyAt - Date.now()) / 1000)) },
                        get clock() { return String(Math.floor(this.left / 60)).padStart(2, '0') + ':' + String(this.left % 60).padStart(2, '0') },
                    }"
                    x-init="tick(); setInterval(() => tick(), 1000)"
                    class="space-y-2 text-sm"
                >
                    <div class="flex items-center gap-2 font-medium">
                        <x-filament::loading-indicator class="h-4 w-4" />
                        {{ __('Setting up :host (DNS and SSL)', ['host' => $subdomain['host']]) }}
                    </div>
                    <div x-show="left > 0">
                        {{ __('Expected to be live in') }}
                        <span class="font-mono text-base font-semibold" x-text="clock"></span>
                    </div>
                    <div class="rp-meter" x-show="left > 0" aria-hidden="true"><i x-bind:style="'width:' + Math.min(100, Math.max(4, 100 - (left / 600) * 100)) + '%'"></i></div>
                    <div x-show="left === 0" x-cloak class="text-warning-600 dark:text-warning-400">
                        {{ __('This is taking longer than usual. We keep checking automatically.') }}
                    </div>
                    {{-- info-tip:keep (live status while the subdomain is being set up: tells the reseller nothing is needed) --}}
                    <div class="text-gray-500 dark:text-gray-400">
                        {{ __('Nothing to do on your side. Until it is ready, share your store link above; it switches to the new address on its own.') }}
                    </div>
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($status = $this->customDomainStatus())
        <x-filament::section>
            <div class="space-y-2 text-sm">
                @if ($status['verified'])
                    <div class="font-medium text-success-600 dark:text-success-400">{{ __('Verified: :domain is live.', ['domain' => $status['domain']]) }}</div>
                @else
                    <div class="font-medium">{{ __('Point :domain to us:', ['domain' => $status['domain']]) }}</div>
                    <ul class="list-disc space-y-1 pl-5 text-gray-600 dark:text-gray-300">
                        <li>{{ __('At your domain provider, add a CNAME record for :domain pointing to :target (or an A record with the same IP address).', ['domain' => $status['domain'], 'target' => $status['target']]) }}</li>
                        <li>{{ __('Then press Check DNS. It can take a few hours for the change to spread.') }}</li>
                    </ul>
                    <x-filament::button size="sm" wire:click="verifyDomain">{{ __('Check DNS') }}</x-filament::button>
                @endif
            </div>
        </x-filament::section>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="rp-action-bar">
            <x-filament::button type="submit" size="lg">
                {{ __('Save changes') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
