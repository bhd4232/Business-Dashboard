<x-filament-panels::page>
    @php($setCompany = app(\App\Services\CompanyContext::class)->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-sparkles"
            :title="__('Prompt Enhancer')"
            :description="__('The model, key and house style behind the Enhance prompt button. Each guide below is added to the prompt for that kind of image, so staff do not have to repeat the company style every time.')"
            :chips="[[
                'label' => $setCompany?->name ?? __('No company selected'),
                'tone' => $setCompany ? 'info' : 'warn',
            ]]"
        />

        @if (! $this->hasSelectedCompany())
            <div class="zz-set-empty">
                {{ __('Select a single company from the switcher above to configure the Prompt Enhancer.') }}
            </div>
        @else
            <form wire:submit="save" id="prompt-enhancer-settings-form" class="zz-set-form">
                {{ $this->form }}
            </form>
        @endif
    </div>
</x-filament-panels::page>
