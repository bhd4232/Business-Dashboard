<x-filament-panels::page>
    @php($setCandidates = $this->isConfigured() && ! $loadError ? $this->candidates() : [])

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-arrow-uturn-left"
            :eyebrow="__('Settings · Deployment')"
            :title="__('App Versions')"
            :description="__('The last few deployments that finished successfully, newest first. Rolling back changes the app code only; it never touches the database.')"
            :chips="[
                ['label' => $this->isConfigured() ? __('Coolify connected') : __('Coolify not configured'), 'tone' => $this->isConfigured() ? 'ok' : 'warn'],
                ['label' => count($setCandidates).' '.__('rollback targets'), 'tone' => $setCandidates ? 'info' : 'neutral'],
            ]"
        />

        @if (! $this->isConfigured())
            <x-filament::section :heading="__('Not connected to Coolify yet')" class="zz-set-section">
                <p style="font-size: .875rem; color: var(--ol-muted);">
                    {{ __('Fill in and save the Coolify instance URL, API token, and Application UUID on the') }}
                    <a href="{{ \App\Filament\Pages\CoolifyDeploymentSettings::getUrl() }}" style="text-decoration: underline; font-weight: 600;">{{ __('Deployment Settings') }}</a>
                    {{ __('page first, then use its "Test Connection" button to confirm it works. Recent deployments will then show up here.') }}
                </p>
            </x-filament::section>
        @elseif ($loadError)
            <x-filament::section :heading="__('Could not load recent deployments')" class="zz-set-section">
                <p style="font-size: .875rem; color: rgb(220 38 38);">{{ $loadError }}</p>
                <p style="font-size: .8rem; color: var(--ol-muted); margin-top: .5rem;">
                    {{ __('Double-check the credentials on') }}
                    <a href="{{ \App\Filament\Pages\CoolifyDeploymentSettings::getUrl() }}" style="text-decoration: underline; font-weight: 600;">{{ __('Deployment Settings') }}</a>.
                </p>
            </x-filament::section>
        @else
            <x-filament::section
                :heading="\App\Support\InfoTip::heading(__('Roll back to a previous version'), __('These are the last few deployments that finished successfully, newest first — the currently-live version is not shown, since rolling back to it would do nothing. Rolling back only changes the app\'s code; it never touches the database.'))"
                class="zz-set-section"
            >
                @if (empty($setCandidates))
                    <p style="font-size: .875rem; color: var(--ol-muted);">{{ __('No earlier finished deployment was found to roll back to yet.') }}</p>
                @else
                    <div class="zz-set-rows">
                        @foreach ($setCandidates as $deployment)
                            <div class="zz-set-row">
                                <div class="zz-set-row-main">
                                    <span class="zz-set-row-id">{{ \Illuminate\Support\Str::substr($deployment['commit'], 0, 7) }}</span>
                                    <span class="zz-set-row-title">{{ $deployment['commit_message'] ?: '—' }}</span>
                                    <span class="zz-set-row-meta">
                                        @if ($deployment['created_at'])
                                            {{ __('Deployed') }} {{ \Illuminate\Support\Carbon::parse($deployment['created_at'])->diffForHumans() }}
                                        @endif
                                    </span>
                                </div>

                                <x-filament::button
                                    color="danger"
                                    size="sm"
                                    icon="heroicon-m-arrow-uturn-left"
                                    wire:click="mountAction('rollback', { commit: '{{ $deployment['commit'] }}' })"
                                >
                                    {{ __('Rollback to this version') }}
                                </x-filament::button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
