<?php

namespace App\Http\Controllers;

use App\Services\CompanySettingsService;
use App\Support\Pwa;
use Illuminate\Http\JsonResponse;

/**
 * Web app manifest of one panel (admin, reseller, investor), so the panel
 * installs as its own phone app. Public on purpose -- the browser fetches a
 * manifest without a session. The company comes from the same host rule as
 * the panel itself (the reseller / investor routes run the panel's
 * company-resolving middleware), so it never shows another company's name.
 */
class PwaManifestController extends Controller
{
    public function __invoke(string $panel): JsonResponse
    {
        $path = '/'.Pwa::path($panel);
        $company = Pwa::company();
        $color = Pwa::themeColor($company);
        $icon = app(CompanySettingsService::class)->appIconUrl($company);

        $manifest = [
            'name' => Pwa::appName($panel, $company),
            'short_name' => Pwa::shortName($panel),
            'id' => $path,
            'start_url' => $path,
            'scope' => $path.'/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'lang' => app()->getLocale(),
            'theme_color' => $color,
            'background_color' => '#ffffff',
        ];

        if ($icon) {
            $manifest['icons'] = [
                ['src' => $icon, 'sizes' => '192x192', 'purpose' => 'any'],
                ['src' => $icon, 'sizes' => '512x512', 'purpose' => 'any'],
            ];
        }

        return response()->json($manifest, 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
