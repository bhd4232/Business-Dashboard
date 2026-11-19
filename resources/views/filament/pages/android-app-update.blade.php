@php
    $latest = $this->latest();
@endphp

<x-filament-panels::page>
    @vite('resources/js/android-app-update.js')

    <div x-data="window.zzAndroidAppUpdate(@js($this->scriptConfig()))" x-init="init()" style="display: grid; gap: 1rem;">
        <x-filament::section :heading="__('Newest version')">
            @if ($latest)
                <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .35rem 1.25rem; font-size: .875rem;">
                    <dt>{{ __('Version') }}</dt>
                    <dd style="font-weight: 600;">{{ $latest->version_name }} ({{ $latest->version_code }})</dd>

                    <dt>{{ __('Published') }}</dt>
                    <dd>{{ $latest->published_at?->diffForHumans() ?? '—' }}</dd>

                    <dt>{{ __('Size') }}</dt>
                    <dd>{{ number_format($latest->apk_size / 1048576, 1) }} MB</dd>

                    <dt>{{ __('Installed on this phone') }}</dt>
                    <dd>
                        <span x-show="installed" x-text="installed ? installed.versionName + ' (' + installed.versionCode + ')' : ''"></span>
                        <span x-show="!installed" style="color: rgb(113 113 122);">{{ __('Not the app (a browser)') }}</span>
                    </dd>
                </dl>

                @if (filled($latest->release_notes))
                    <div style="margin-top: 1rem;">
                        <div style="font-weight: 600; font-size: .875rem; margin-bottom: .25rem;">{{ __('What is new') }}</div>
                        <div style="white-space: pre-line; font-size: .875rem;">{{ $latest->release_notes }}</div>
                    </div>
                @endif
            @else
                <p style="font-size: .875rem;">{{ __('No app version has been published yet.') }}</p>
            @endif
        </x-filament::section>

        @if ($latest)
            <x-filament::section>
                {{-- In the app --}}
                <div x-show="phase === 'checking'" style="font-size: .875rem;">{{ __('Checking…') }}</div>

                <div x-show="phase === 'up-to-date'" style="font-size: .875rem; font-weight: 600;">{{ __('You have the newest version.') }}</div>

                <div x-show="phase === 'available' || phase === 'error'" style="display: grid; gap: .75rem; justify-items: start;">
                    <p x-show="phase === 'available'" style="font-size: .875rem; font-weight: 600;">{{ __('A new version is ready to install.') }}</p>
                    <p x-show="phase === 'error'" x-text="message" style="font-size: .875rem; color: rgb(220 38 38);"></p>
                    <x-filament::button x-show="installed" x-on:click="update()" icon="heroicon-m-arrow-down-tray">{{ __('Update') }}</x-filament::button>
                </div>

                <div x-show="phase === 'downloading' || phase === 'verifying' || phase === 'installing'" style="display: grid; gap: .5rem;">
                    <p style="font-size: .875rem; font-weight: 600;">
                        <span x-show="phase === 'downloading'">{{ __('Downloading…') }} <span x-text="percent + '%'"></span></span>
                        <span x-show="phase === 'verifying'">{{ __('Checking the file…') }}</span>
                        <span x-show="phase === 'installing'">{{ __('Confirm the installation in Android\'s window.') }}</span>
                    </p>
                    <div style="height: .5rem; border-radius: .25rem; background: rgb(228 228 231); overflow: hidden;">
                        <div :style="'height: 100%; background: rgb(var(--primary-600)); width: ' + (phase === 'downloading' ? percent : 100) + '%'"></div>
                    </div>
                </div>

                <div x-show="phase === 'permission'" style="display: grid; gap: .75rem; justify-items: start;">
                    <p style="font-size: .875rem;">{{ __('Android needs your permission to install updates from this app. Allow it, come back, and press Update again.') }}</p>
                    <x-filament::button x-on:click="openInstallSettings()" icon="heroicon-m-cog-6-tooth">{{ __('Open the permission setting') }}</x-filament::button>
                </div>

                {{-- In a browser --}}
                <div x-show="phase === 'browser'" style="display: grid; gap: .75rem; justify-items: start;">
                    <p style="font-size: .875rem;">{{ __('Download the app and open the file to install it.') }}</p>
                    <x-filament::button x-on:click="download()" icon="heroicon-m-arrow-down-tray">{{ __('Download the app') }}</x-filament::button>
                </div>

                {{-- In an older app that cannot update itself --}}
                <div x-show="phase === 'old-app'" style="display: grid; gap: .75rem; justify-items: start;">
                    <p style="font-size: .875rem;">{{ __('This version of the app cannot update itself. Open this page in your phone\'s browser (for example Chrome), download the app there, and install it once. After that it updates from here.') }}</p>
                    <x-filament::button color="gray" x-on:click="copyPageLink()" icon="heroicon-m-clipboard-document">{{ __('Copy the page link') }}</x-filament::button>
                    <p x-show="copied" style="font-size: .8rem;">{{ __('Copied.') }}</p>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
