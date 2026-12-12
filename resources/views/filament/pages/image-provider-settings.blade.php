<x-filament-panels::page>
    @php($setCompany = app(\App\Services\CompanyContext::class)->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-key"
            :title="__('Image Providers')"
            :description="__('Add one or more providers, each with its own model and API key. Staff pick which one to use in the Image Generation tool. Keys are stored encrypted per company.')"
            :chips="[[
                'label' => $setCompany?->name ?? __('No company selected'),
                'tone' => $setCompany ? 'info' : 'warn',
            ]]"
        />

        @if (! $this->hasSelectedCompany())
            <div class="zz-set-empty">
                {{ __('Select a single company from the switcher above to configure its image providers.') }}
            </div>
        @else
            <form wire:submit="save" id="image-provider-settings-form" class="zz-set-form">
                {{ $this->form }}
            </form>
        @endif
    </div>
</x-filament-panels::page>
