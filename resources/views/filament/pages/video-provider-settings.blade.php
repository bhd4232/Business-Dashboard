<x-filament-panels::page>
    @php($setCompany = app(\App\Services\CompanyContext::class)->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-key"
            :title="__('Video Providers')"
            :description="__('Add the providers that may render videos for this company, each with its own model and API key. A finished video can also be copied to a Google Drive folder.')"
            :chips="[[
                'label' => $setCompany?->name ?? __('No company selected'),
                'tone' => $setCompany ? 'info' : 'warn',
            ]]"
        />

        @if (! $this->hasSelectedCompany())
            <div class="zz-set-empty">
                {{ __('Select a single company from the switcher above to configure its video providers.') }}
            </div>
        @else
            <form wire:submit="save" id="video-provider-settings-form" class="zz-set-form">
                {{ $this->form }}
            </form>
        @endif
    </div>
</x-filament-panels::page>
