<x-filament-panels::page>
    @php
        $company = $this->settingsCompany();
    @endphp

    @if ($company)
        @php
            $profile = app(\App\Services\CompanySettingsService::class)->profile($company);
            $logo = $profile['logo_url'] ?? null;
            $initial = mb_strtoupper(mb_substr((string) $company->name, 0, 1));
            $stamp = $company->dashboard_color ?: \App\Services\DynamicColorService::DEFAULT_COLOR;
            $sections = [
                ['zz-co-profile', __('Business Profile')],
                ['zz-co-branding', __('Branding')],
                ['zz-co-color', __('Dashboard Color')],
                ['zz-co-invoice', __('Invoice Settings')],
                ['zz-co-documents', __('Purchase Documents')],
                ['zz-co-shipping', __('Shipping Zones')],
            ];
        @endphp

        <div class="zz-co-settings-shell">
            <section class="zz-co-hero zz-co-settings-hero">
                <div class="zz-co-hero-id">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="" class="zz-co-hero-logo">
                    @else
                        <span class="zz-co-hero-avatar" style="--co: {{ $stamp }}">{{ $initial }}</span>
                    @endif
                    <div class="zz-co-hero-name">
                        <span class="zz-co-kicker">{{ __('Company Settings') }}</span>
                        <h2>{{ $company->name }}</h2>
                        <p>{{ collect([$company->business_type, $company->slug])->filter()->implode(' · ') ?: '—' }}</p>
                    </div>
                    <span class="zz-co-chip {{ $company->is_active ? 'is-ok' : 'is-bad' }}">
                        {{ $company->is_active ? __('Active') : __('Inactive') }}
                    </span>
                </div>

                <div class="zz-co-hero-facts">
                    <div class="zz-co-dossier-fact">
                        <span>{{ __('Invoice prefix') }}</span>
                        <b>{{ $company->invoice_prefix }}</b>
                    </div>
                    <div class="zz-co-dossier-fact">
                        <span>{{ __('Currency') }}</span>
                        <b>{{ $company->currency }}</b>
                    </div>
                    <div class="zz-co-dossier-fact">
                        <span>{{ __('Timezone') }}</span>
                        <b>{{ $company->timezone }}</b>
                    </div>
                    <div class="zz-co-dossier-fact">
                        <span>{{ __('Color') }}</span>
                        <b class="zz-co-swatch-line">
                            <i class="zz-co-swatch" style="--co: {{ $stamp }}"></i>
                            {{ $stamp }}
                        </b>
                    </div>
                </div>
            </section>

            <div class="zz-co-settings-grid">
                <aside class="zz-co-jump" aria-label="{{ __('On this page') }}">
                    <span class="zz-co-jump-title">{{ __('On this page') }}</span>
                    @foreach ($sections as $index => [$anchor, $label])
                        <a href="#{{ $anchor }}" class="zz-co-jump-link">
                            <em>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</em>
                            <span>{{ $label }}</span>
                        </a>
                    @endforeach
                </aside>

                <form id="company-settings-form" wire:submit="save" class="zz-co-settings-form">
                    {{ $this->form }}
                </form>
            </div>
        </div>
    @else
        <x-filament::empty-state
            heading="Select a company to edit settings"
            description="Company Settings is company-specific. Choose a company from the top-bar company switcher to load its profile, branding, shipping, and invoice settings."
            icon="heroicon-o-building-office-2"
        />
    @endif
</x-filament-panels::page>
