<?php

namespace App\Support;

use App\Filament\Reseller\Pages\Dashboard;
use App\Models\Company;
use App\Services\CompanySettingsService;
use App\Services\DynamicColorService;
use App\Services\StorefrontSiteConfigService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * The reseller portal as an installable browser app (owner request 2026-12-17). Not a store app and not
 * Capacitor: a web app manifest, a service worker and icons, so Chrome offers "Install app" and the portal
 * opens from the phone's home screen like any other app. Everything is per company (name, colour, logo)
 * because each company has its own portal host.
 *
 * The scope is the whole portal host: on that host every path outside the portal already goes to it
 * (RestrictPortalHosts), so the installed app never opens a page that is not the portal's.
 */
class ResellerPwa
{
    /** The icons the manifest lists: two square ones and one with the safe zone of a masked (round, squircle) icon. */
    public const ICON_VARIANTS = ['192', '512', 'maskable'];

    /** The iPhone's home-screen icon (apple-touch-icon): Apple's own size; not in the manifest, which lists the others. */
    public const TOUCH_ICON = '180';

    public static function themeColor(?Company $company): string
    {
        return $company?->storefrontSetting?->normalizedThemeColor() ?? DynamicColorService::DEFAULT_COLOR;
    }

    public static function name(?Company $company): string
    {
        return trim((string) app(CompanySettingsService::class)->name($company)) ?: (string) config('app.name');
    }

    /** What the phone writes under the icon: short, as phones cut it at about twelve letters. */
    public static function shortName(?Company $company): string
    {
        return Str::limit(self::name($company), 12, '');
    }

    /** @return array<string, mixed> */
    public static function manifest(?Company $company): array
    {
        $icon = fn (string $variant, string $size, string $purpose): array => [
            'src' => route('filament.reseller.pwa.icon', ['variant' => $variant], false),
            'sizes' => $size,
            'type' => 'image/png',
            'purpose' => $purpose,
        ];

        return [
            'id' => '/portal',
            'name' => self::name($company),
            'short_name' => self::shortName($company),
            'description' => __('Reseller portal of :company', ['company' => self::name($company)]),
            'lang' => str_replace('_', '-', app()->getLocale()),
            // Straight to the dashboard (a signed-out reseller goes on to the sign-in page): "/portal" itself only redirects there.
            'start_url' => Dashboard::getUrl(['source' => 'app'], false, 'reseller'),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#ffffff',
            'theme_color' => self::themeColor($company),
            'icons' => [
                $icon('192', '192x192', 'any'),
                $icon('512', '512x512', 'any'),
                $icon('maskable', '512x512', 'maskable'),
            ],
        ];
    }

    /**
     * The service worker. It exists so the browser treats the portal as an app and so an installed app that is
     * opened without internet says so instead of showing the browser's dinosaur. It caches nothing: every page
     * of the portal is private to the signed-in reseller, so nothing of it may be kept on the phone.
     */
    public static function serviceWorker(): string
    {
        $offline = '<!doctype html><html lang="'.e(str_replace('_', '-', app()->getLocale())).'"><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e(__('No internet connection')).'</title>'
            .'<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif;background:#fff;color:#111;text-align:center;padding:24px}'
            .'h1{font-size:1.25rem;margin:0 0 .5rem}p{margin:0 0 1.25rem;color:#555}button{font:inherit;padding:.65rem 1.25rem;border:0;border-radius:.75rem;background:#111;color:#fff}</style></head>'
            .'<body><main><h1>'.e(__('No internet connection')).'</h1><p>'.e(__('Check your connection, then try again.')).'</p>'
            .'<button type="button" onclick="location.reload()">'.e(__('Try again')).'</button></main></body></html>';

        return "// Reseller portal service worker. It keeps nothing on the phone: it only answers when the page cannot be reached.\n"
            .'const OFFLINE_PAGE = '.json_encode($offline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).";\n"
            ."self.addEventListener('install', () => self.skipWaiting());\n"
            ."self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));\n"
            ."self.addEventListener('fetch', (event) => {\n"
            ."    if (event.request.mode !== 'navigate') {\n"
            ."        return;\n"
            ."    }\n"
            ."    event.respondWith(fetch(event.request).catch(() => new Response(OFFLINE_PAGE, {\n"
            ."        status: 503,\n"
            ."        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },\n"
            ."    })));\n"
            ."});\n";
    }

    /**
     * The PNG of one icon: the company's logo on white, or (no logo, or one that cannot be read, such as an SVG)
     * a shopping bag in the store's colour. Cached, as it is asked for by every phone that installs the app.
     */
    public static function iconPng(?Company $company, string $variant): string
    {
        $variant = in_array($variant, [...self::ICON_VARIANTS, self::TOUCH_ICON], true) ? $variant : '512';
        $logoPath = $company ? app(CompanySettingsService::class)->logoPath($company) : null;
        $color = self::themeColor($company);
        // A logo on a remote disk arrives as a data: URI (CompanySettingsService::logoPath()), a local one as a file path.
        $logoStamp = match (true) {
            $logoPath === null => 'none',
            str_starts_with($logoPath, 'data:') => md5($logoPath),
            is_file($logoPath) => filemtime($logoPath).'-'.filesize($logoPath),
            default => 'none',
        };

        // Kept as text: not every cache store (the database one, for example) holds raw bytes.
        $encoded = Cache::remember(
            'reseller-pwa-icon:'.($company?->getKey() ?? 0).':'.$variant.':'.md5($color.'|'.$logoPath.'|'.$logoStamp),
            now()->addDay(),
            fn (): string => base64_encode(self::drawIcon($logoPath, $color, $variant)),
        );

        return (string) base64_decode($encoded, true);
    }

    protected static function logoBytes(?string $logoPath): ?string
    {
        if ($logoPath === null || $logoPath === '') {
            return null;
        }

        if (str_starts_with($logoPath, 'data:')) {
            $bytes = base64_decode(substr($logoPath, (int) strpos($logoPath, ',') + 1), true);

            return $bytes === false || $bytes === '' ? null : $bytes;
        }

        $bytes = is_file($logoPath) ? @file_get_contents($logoPath) : false;

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    protected static function drawIcon(?string $logoPath, string $color, string $variant): string
    {
        $size = $variant === 'maskable' ? 512 : (int) $variant;
        $manager = new ImageManager(new Driver);

        $logoBytes = self::logoBytes($logoPath);

        if ($logoBytes !== null) {
            try {
                // A masked icon keeps about the middle 80% visible, so its logo is smaller.
                $inner = (int) round($size * ($variant === 'maskable' ? 0.5 : 0.7));
                $logo = $manager->read($logoBytes)->scale(width: $inner, height: $inner);
                $canvas = $manager->create($size, $size)->fill('#ffffff');
                $canvas->place($logo, 'center');

                return (string) $canvas->toPng();
            } catch (Throwable) {
                // Not an image GD can read: the bag below.
            }
        }

        $glyph = StorefrontSiteConfigService::isDarkColor($color) ? '#ffffff' : '#111111';
        $unit = $variant === 'maskable' ? 0.8 : 1.0;
        $canvas = $manager->create($size, $size)->fill($color);
        // Measures are fractions of the icon, shrunk toward its middle for the masked one.
        $at = fn (float $fraction): int => (int) round($size * (0.5 + ($fraction - 0.5) * $unit));
        $len = fn (float $fraction): int => (int) round($size * $fraction * $unit);

        // The handle: a white ring whose lower half the bag then covers.
        $canvas->drawCircle($at(0.5), $at(0.4), fn ($circle) => $circle->radius($len(0.15))->background($glyph));
        $canvas->drawCircle($at(0.5), $at(0.4), fn ($circle) => $circle->radius($len(0.1))->background($color));
        $canvas->drawRectangle($at(0.27), $at(0.4), fn ($rect) => $rect->size($len(0.46), $len(0.34))->background($glyph));

        return (string) $canvas->toPng();
    }
}
