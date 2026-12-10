<x-filament-panels::page>
@php
    $company = $this->getRecord();
    $settings = app(\App\Services\CompanySettingsService::class)->profile($company);
    $logo = $settings['logo_url'] ?? null;
    $darkLogo = $settings['dark_logo_url'] ?? null;
    $initial = mb_strtoupper(mb_substr((string) $company->name, 0, 1));
    $stamp = $company->dashboard_color ?: \App\Services\DynamicColorService::DEFAULT_COLOR;
    $foreground = match ($company->dashboard_color_foreground) {
        \App\Services\DynamicColorService::FOREGROUND_WHITE => __('White'),
        \App\Services\DynamicColorService::FOREGROUND_DARK => __('Dark'),
        default => __('Auto — white on dark, dark on light'),
    };
@endphp

<div class="zz-co-dossier">
    <section class="zz-co-dossier-hero">
        <div class="zz-co-dossier-id">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="zz-co-dossier-logo">
            @else
                <span class="zz-co-dossier-avatar" style="--co: {{ $stamp }}">{{ $initial }}</span>
            @endif
            <div class="zz-co-dossier-name">
                <span class="zz-co-kicker">{{ __('Company Profile') }}</span>
                <h2>{{ $company->name }}</h2>
                <p>{{ collect([$company->business_type, $company->slug])->filter()->implode(' · ') ?: '—' }}</p>
            </div>
            <span class="zz-co-chip {{ $company->is_active ? 'is-ok' : 'is-bad' }}">
                {{ $company->is_active ? __('Active') : __('Inactive') }}
            </span>
        </div>

        <div class="zz-co-dossier-facts">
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

    <div class="zz-co-dossier-grid">
        <div class="zz-co-dossier-col">
            <section class="zz-co-sheet">
                <header class="zz-co-sheet-head"><h3>{{ __('Contact') }}</h3></header>
                <dl class="zz-co-facts">
                    <div>
                        <dt>{{ __('Email') }}</dt>
                        <dd>
                            @if ($company->email)
                                <a href="mailto:{{ $company->email }}">{{ $company->email }}</a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>{{ __('Phone') }}</dt>
                        <dd>
                            @if ($company->phone)
                                <a href="tel:{{ $company->phone }}">{{ $company->phone }}</a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="zz-co-fact-wide">
                        <dt>{{ __('Address') }}</dt>
                        <dd>{{ $company->address ?: '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="zz-co-sheet">
                <header class="zz-co-sheet-head"><h3>{{ __('Registration') }}</h3></header>
                <dl class="zz-co-facts">
                    <div>
                        <dt>{{ __('BIN Number') }}</dt>
                        <dd>{{ $company->bin_number ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('IRC Number') }}</dt>
                        <dd>{{ $company->irc_number ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('TIN Number') }}</dt>
                        <dd>{{ $company->tin_number ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Authorized Signatory Name') }}</dt>
                        <dd>{{ $company->signatory_name ?: '—' }}</dd>
                    </div>
                    <div class="zz-co-fact-wide">
                        <dt>{{ __('Signatory Title') }}</dt>
                        <dd>{{ $company->signatory_title ?: '—' }}</dd>
                    </div>
                </dl>
            </section>
        </div>

        <div class="zz-co-dossier-col">
            <section class="zz-co-sheet">
                <header class="zz-co-sheet-head">
                    <h3>{{ __('Storefront') }}</h3>
                    @if ($company->domain)
                        <span class="zz-co-vmark {{ $company->domain_verified ? 'is-ok' : '' }}">
                            {{ $company->domain_verified ? __('Verified') : __('Not verified') }}
                        </span>
                    @endif
                </header>
                @if ($company->domain)
                    <p class="zz-co-domain">{{ $company->domain }}</p>
                @else
                    <p class="zz-co-empty">{{ __('No storefront domain is connected to this company.') }}</p>
                @endif
            </section>

            <section class="zz-co-sheet">
                <header class="zz-co-sheet-head"><h3>{{ __('Branding') }}</h3></header>
                <div class="zz-co-brand">
                    <figure>
                        <span>{{ __('Light logo') }}</span>
                        @if ($logo)
                            <img src="{{ $logo }}" alt="{{ $company->name }}">
                        @else
                            <em>{{ __('Not uploaded') }}</em>
                        @endif
                    </figure>
                    <figure>
                        <span>{{ __('Dark logo') }}</span>
                        @if ($darkLogo)
                            <img src="{{ $darkLogo }}" alt="{{ $company->name }}">
                        @else
                            <em>{{ __('Not uploaded') }}</em>
                        @endif
                    </figure>
                </div>
                <dl class="zz-co-facts">
                    <div class="zz-co-fact-wide">
                        <dt>{{ __('Button text color') }}</dt>
                        <dd>{{ $foreground }}</dd>
                    </div>
                </dl>
            </section>

            <section class="zz-co-sheet">
                <header class="zz-co-sheet-head"><h3>{{ __('Record') }}</h3></header>
                <dl class="zz-co-facts">
                    <div>
                        <dt>{{ __('Created') }}</dt>
                        <dd>{{ $company->created_at?->localFormat('d M Y') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Updated') }}</dt>
                        <dd>{{ $company->updated_at?->localFormat('d M Y') ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Resellers') }}</dt>
                        <dd>{{ $company->reseller_module_enabled ? __('On') : __('Off') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Trade Portal') }}</dt>
                        <dd>{{ $company->trade_portal_enabled ? __('On') : __('Off') }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</div>
</x-filament-panels::page>
