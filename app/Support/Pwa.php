<?php

namespace App\Support;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\DynamicColorService;
use Illuminate\Contracts\View\View;

/**
 * Phone-app (PWA) settings of the three Filament panels: the ERP ("admin"),
 * the reseller portal and the investor portal. Each panel installs as its own
 * Home Screen app -- own name, start page and scope -- through a manifest
 * served at "<panel path>/manifest.webmanifest" (PwaManifestController) and
 * the head tags rendered by head().
 */
final class Pwa
{
    /** @var array<string, string> panel id => panel path */
    public const PANELS = [
        'admin' => 'admin',
        'reseller' => 'portal',
        'investor' => 'investor',
    ];

    public static function path(string $panel): string
    {
        return self::PANELS[$panel] ?? abort(404);
    }

    public static function manifestUrl(string $panel): string
    {
        return route('pwa.manifest.'.$panel);
    }

    /** Company whose branding the panel shows: the resolved portal company, else the selected / default one. */
    public static function company(): ?Company
    {
        $context = app(CompanyContext::class);

        if ($context->hasCompany() && ! $context->isAllCompanies()) {
            return $context->company();
        }

        return auth()->guest() ? Company::defaultCompany() : null;
    }

    public static function appName(string $panel, ?Company $company): string
    {
        $name = app(CompanySettingsService::class)->name($company);

        return match ($panel) {
            'reseller' => __(':company Reseller', ['company' => $name]),
            'investor' => __(':company Investor', ['company' => $name]),
            default => __(':company ERP', ['company' => $name]),
        };
    }

    public static function shortName(string $panel): string
    {
        return match ($panel) {
            'reseller' => __('Reseller'),
            'investor' => __('Investor'),
            default => __('ERP'),
        };
    }

    public static function themeColor(?Company $company): string
    {
        $hex = (string) $company?->dashboard_color;

        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? $hex : DynamicColorService::DEFAULT_COLOR;
    }

    /** `<link rel="manifest">` plus the Apple Home Screen tags, for PanelsRenderHook::HEAD_END. */
    public static function head(string $panel): View
    {
        $company = self::company();

        return view('filament.partials.pwa-head', [
            'manifestUrl' => self::manifestUrl($panel),
            'appName' => self::appName($panel, $company),
            'shortName' => self::shortName($panel),
            'iconUrl' => app(CompanySettingsService::class)->appIconUrl($company),
            'themeColor' => self::themeColor($company),
        ]);
    }

    /** "Install on your phone" note for the login page (PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE). */
    public static function installBanner(): View
    {
        return view('filament.partials.pwa-install-banner');
    }
}
