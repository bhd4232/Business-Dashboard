<x-filament-panels::page>
    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-rocket-launch"
            :eyebrow="__('Settings · Getting started')"
            :title="__('Product Setup')"
            :description="__('Finish the client-ready setup after installation: company identity, currency, timezone, date format, onboarding and the licence details. Nothing here changes existing records.')"
            :chips="[
                ['label' => $companyName ?: __('Company name missing'), 'tone' => $companyName ? 'info' : 'warn'],
                ['label' => $onboardingCompleted ? __('Onboarding complete') : __('Onboarding open'), 'tone' => $onboardingCompleted ? 'ok' : 'warn'],
                ['label' => $demoMode ? __('Demo mode on') : __('Live mode'), 'tone' => $demoMode ? 'warn' : 'ok'],
            ]"
        />

        <div class="zz-set-form">
            {{ $this->content }}
        </div>
    </div>
</x-filament-panels::page>
