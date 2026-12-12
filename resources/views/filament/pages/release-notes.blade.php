<x-filament-panels::page>
    @php($releaseState = $this->releaseState())
    @php($release = $releaseState['installed'])
    @php($availableRelease = $releaseState['available'])

    <x-settings.shell>
        <x-settings.hero
            icon="heroicon-o-document-text"
            :eyebrow="__('Settings · Versions')"
            :title="__('Release Notes')"
            :description="__('What changed in each release this user has acknowledged, plus the production update rules. The installed version and the endpoint are shown first; an unacknowledged deployment appears as an update to approve.')"
            :chips="[
                ['label' => 'v'.($release['version'] ?? '—'), 'tone' => 'info'],
                ['label' => ($release['type_label'] ?? __('Release')), 'tone' => 'neutral'],
                ['label' => ($releaseState['update_available'] && $availableRelease) ? __('Update awaiting approval') : __('Up to date'), 'tone' => ($releaseState['update_available'] && $availableRelease) ? 'warn' : 'ok'],
            ]"
        />

        @if ($releaseState['update_available'] && $availableRelease)
            <x-filament::section
                icon="heroicon-o-arrow-up-circle"
                icon-color="warning"
                :heading="\App\Support\InfoTip::heading(__('Update available: v').$availableRelease['version'], __('The newer deployment is ready, but this user has not activated it. Only Upgrade App acknowledges the release and reloads the client.'))"
            >
                <x-slot name="afterHeader">
                    <x-filament::badge color="warning" icon="heroicon-m-bell-alert">
                        {{ __('Awaiting your approval') }}
                    </x-filament::badge>
                </x-slot>

                {{-- info-tip:keep (warning before upgrading) --}}
                <p style="font-size: .875rem; color: var(--ol-muted);">
                    {{ __('Your installed release remains identified separately below. Save unfinished work before upgrading.') }}
                </p>

                <x-slot name="footer">
                    <x-filament::button
                        type="button"
                        color="warning"
                        icon="heroicon-o-arrow-up-circle"
                        x-on:click="$dispatch('open-modal', { id: 'app-upgrade-confirmation' })"
                    >
                        {{ __('Upgrade App') }}
                    </x-filament::button>
                </x-slot>
            </x-filament::section>
        @endif

        {{-- info-tip:keep (the release date, a live value) --}}
        <x-filament::section
            icon="heroicon-o-rocket-launch"
            icon-color="primary"
            :heading="\App\Support\InfoTip::heading(__('Installed version: v').$release['version'], __('Release History below is limited to the version this user has acknowledged.'))"
            :description="__('Released').' '.($release['date'] ?? __('date not available')).($release['short_commit'] ? ' - '.__('Commit').' '.$release['short_commit'] : '')"
        >
            <x-slot name="afterHeader">
                <x-filament::badge color="primary" icon="heroicon-m-tag">
                    {{ $release['type_label'] }}
                </x-filament::badge>
            </x-slot>

            <x-slot name="footer">
                <x-filament::button
                    tag="a"
                    :href="route('health.version')"
                    target="_blank"
                    rel="noreferrer"
                    color="gray"
                    icon="heroicon-m-arrow-top-right-on-square"
                >
                    {{ __('Open Version Endpoint') }}
                </x-filament::button>
            </x-slot>
        </x-filament::section>

        <x-filament::section
            icon="heroicon-o-clock"
            :heading="\App\Support\InfoTip::heading(__('Release History'), __('User-facing improvements, fixes, and operational changes by version.'))"
        >
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @forelse ($this->changelogEntries() as $entry)
                    <article class="py-6 first:pt-0 last:pb-0">
                        <header class="mb-4">
                            <div class="min-w-0">
                                <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                                    v{{ $entry['version'] }}
                                </h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $entry['date'] }} - {{ $entry['release_type'] }}
                                </p>
                            </div>
                        </header>

                        <div class="space-y-5 break-words">
                            @foreach ($entry['sections'] as $section)
                                <section>
                                    <h4 class="text-sm font-semibold text-gray-950 dark:text-white">
                                        {{ $section['title'] }}
                                    </h4>
                                    <ul class="mt-2 list-disc space-y-1 ps-5 text-sm text-gray-700 dark:text-gray-300">
                                        @foreach ($section['items'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <x-filament::empty-state
                        heading="No release notes published"
                        description="Published release notes will appear here."
                        icon="heroicon-o-document-text"
                    />
                @endforelse
            </div>
        </x-filament::section>

        @if (auth()->user()?->isSuperAdmin())
            <x-filament::section
                icon="heroicon-o-circle-stack"
                icon-color="warning"
                :heading="\App\Support\InfoTip::heading(__('Super Admin Database & Deployment Notes'), __('Technical release details intended only for super administrators.'))"
            >
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse ($this->technicalChangelogEntries() as $entry)
                        <article class="py-6 first:pt-0 last:pb-0">
                            <header class="mb-4">
                                <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                                    v{{ $entry['version'] }}
                                </h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $entry['date'] }}
                                </p>
                            </header>

                            <div class="space-y-5 break-words">
                                @foreach ($entry['sections'] as $section)
                                    <section>
                                        <h4 class="text-sm font-semibold text-gray-950 dark:text-white">
                                            {{ $section['title'] }}
                                        </h4>
                                        <ul class="mt-2 list-disc space-y-1 ps-5 text-sm text-gray-700 dark:text-gray-300">
                                            @foreach ($section['items'] as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ul>
                                    </section>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <x-filament::empty-state
                            heading="No technical notes published"
                            description="Technical release notes will appear here."
                            icon="heroicon-o-wrench-screwdriver"
                        />
                    @endforelse
                </div>
            </x-filament::section>

            <x-filament::section
                icon="heroicon-o-shield-exclamation"
                icon-color="danger"
                :heading="\App\Support\InfoTip::heading(__('Production Update Rules'), __('Follow these safeguards for every live deployment.'))"
            >
                <ul class="list-disc space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-300">
                    <li>{{ __('Create a database backup before every live update.') }}</li>
                    <li>{{ __('Use') }} <code>{{ __('php artisan migrate --force') }}</code> {{ __('for production migrations.') }}</li>
                    <li>{{ __('Never run') }} <code>{{ __('migrate:fresh') }}</code>, <code>{{ __('migrate:refresh') }}</code>, <code>{{ __('migrate:reset') }}</code>{{ __(', or') }} <code>{{ __('db:wipe') }}</code> {{ __('against the live database.') }}</li>
                    <li>{{ __('Update') }} <code>{{ __('CHANGELOG.md') }}</code>{{ __(', the GitHub release notes, and the app version for every release.') }}</li>
                </ul>
            </x-filament::section>
        @endif
    </x-settings.shell>
</x-filament-panels::page>
