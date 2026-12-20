<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Support\ResellerPwa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * What the browser asks for to install the reseller portal as an app (owner request 2026-12-17): the manifest,
 * the icons and the service worker. They are public (the browser asks before anyone signs in) and answer for
 * the company whose portal host they were asked on, like every other page of the portal.
 */
class ResellerPwaController extends Controller
{
    public static function routes(): void
    {
        Route::get('manifest.webmanifest', [self::class, 'manifest'])->name('pwa.manifest');
        Route::get('pwa/icon-{variant}.png', [self::class, 'icon'])->where('variant', '180|192|512|maskable')->name('pwa.icon');
        Route::get('sw.js', [self::class, 'serviceWorker'])->name('pwa.service-worker');
    }

    public function manifest(): JsonResponse
    {
        return response()
            ->json(ResellerPwa::manifest($this->company()), 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=600');
    }

    public function icon(string $variant): Response
    {
        return response(ResellerPwa::iconPng($this->company(), $variant), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Served from the portal's path, so the header lets it control the whole host, which is the app's scope:
     * on a portal host every page outside the portal already redirects into it.
     */
    public function serviceWorker(): Response
    {
        return response(ResellerPwa::serviceWorker(), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    }

    protected function company(): ?Company
    {
        $company = app(CompanyContext::class)->company();

        abort_unless($company instanceof Company, 404);

        return $company;
    }
}
