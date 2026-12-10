@php
    use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
    use App\Support\CompanyMedia;
    use App\Support\StorefrontThemeRegistry;
    use Illuminate\Support\Str;

    $setting = $record;
    $logoUrl = CompanyMedia::filamentPublicUrl($setting->logo, $setting);
    $theme = StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::normalizeTheme($setting->storefrontTheme())] ?? $setting->storefrontTheme();
    $homepage = StorefrontThemeRegistry::templateOptions($setting->storefrontTheme())[$setting->homepageTemplate()] ?? $setting->homepageTemplate();
    $verified = $setting->isNextjs()
        ? (bool) $setting->nextjs_site_domain_verified
        : (bool) $setting->company?->domain_verified;
    $missing = StorefrontSettingResource::missingSetup($setting);
    $readiness = StorefrontSettingResource::readinessSummary($setting);
    $readinessColor = StorefrontSettingResource::readinessColor($setting);
@endphp

<div class="zz-setting-card">
    <div class="zz-setting-card-top">
        <div class="zz-setting-card-media {{ $logoUrl ? '' : 'is-empty' }}">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $setting->company?->name }}" loading="lazy" decoding="async">
            @else
                <x-filament::icon icon="heroicon-o-globe-alt" class="h-5 w-5" />
            @endif
        </div>

        <div class="zz-setting-card-identity">
            <b>{{ $setting->company?->name ?: __('Storefront setting') }}</b>
            <span>{{ $setting->siteTypeLabel() }}</span>
            <span>{{ $setting->siteDomain() ?: '—' }}</span>
        </div>

        <span @class(['zz-setting-card-status', 'is-draft' => ! $setting->is_published])>
            {{ $setting->is_published ? __('Published') : __('Draft') }}
        </span>
    </div>

    <div class="zz-setting-card-chips">
        <span class="zz-setting-card-chip">{{ $theme }}</span>
        <span class="zz-setting-card-chip">{{ $homepage }}</span>
        <span class="zz-setting-card-chip">{{ $verified ? __('Verified') : __('Not verified') }}</span>
    </div>

    <div class="zz-setting-card-readiness">
        <span class="zz-setting-card-chip {{ $readinessColor === 'success' ? 'is-ok' : ($readinessColor === 'warning' ? 'is-warn' : 'is-bad') }}">
            {{ $readiness }}
        </span>
        @if ($missing && $missing !== __('Ready to launch'))
            <span>{{ Str::limit($missing, 100) }}</span>
        @endif
    </div>
</div>
