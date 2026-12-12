<x-filament-panels::page>
    @php($setCompany = app(\App\Services\CompanyContext::class)->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-puzzle-piece"
            :eyebrow="__('Settings · Connections')"
            :title="__('Integrations')"
            :description="__('Payment, SMS, email, webhook and AI connections for the selected company. Courier provider and Meta Ads accounts keep their own pages; this page shows whether at least one is connected and links the AI provider pages.')"
            :chips="[
                ['label' => $setCompany?->name ?? __('No company selected'), 'tone' => $setCompany ? 'info' : 'warn'],
            ]"
        />

        @if ($this->hasSelectedCompany())
            <form id="integrations-form" wire:submit="save" class="zz-set-form">
                {{ $this->form }}
            </form>

            <div class="zz-set-main">
                <h2 class="zz-set-kicker">{{ __('Multi-provider integrations') }} <x-info-tip :text="__('Courier Providers and Meta Ads each manage many providers/ad accounts of their own, so they keep their full dedicated pages — this just shows whether at least one is connected.')" /></h2>
                @livewire(\App\Filament\Pages\IntegrationWidgets\IntegrationStatusWidget::class)
            </div>

            @php($aiProviderLinks = $this->aiToolProviderLinks())

            @if ($aiProviderLinks !== [])
                <div class="zz-set-main">
                    <h2 class="zz-set-kicker">{{ __('AI tool providers') }} <x-info-tip :text="__('Provider, model and API key setup for the AI Tools and Smart Scan. Each opens its own settings page.')" /></h2>

                    <div class="zz-set-grid-2">
                        @foreach ($aiProviderLinks as $link)
                            <a
                                href="{{ $link['url'] }}"
                                wire:navigate
                                class="zz-set-link-card"
                            >
                                <span class="zz-set-hero-icon" aria-hidden="true">
                                    <x-filament::icon :icon="$link['icon']" />
                                </span>

                                <span class="zz-set-row-main">
                                    <span class="zz-set-row-title">{{ $link['label'] }}</span>
                                    <span class="zz-set-row-meta">{{ $link['description'] }}</span>
                                </span>

                                <x-filament::icon icon="heroicon-m-chevron-right" class="zz-set-link-chevron" />
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @else
            <div class="zz-set-empty">
                <strong>{{ __('Select a company to see its integration settings') }}</strong>
                <span>{{ __('Integrations are configured per company. Choose a company from the top-bar company switcher to load its settings.') }}</span>
            </div>
        @endif
    </div>
</x-filament-panels::page>
