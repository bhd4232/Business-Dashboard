<?php

namespace App\Http\Controllers;

use App\Models\ImsWebRelease;
use App\Services\ImsWebReleaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the IMS app's web version (ZamZam One for iPhone, "Add to Home Screen") at /zamzam-one/ from the live build
 * (owner 2026-12-16, docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4). Same origin as the app's API, so no CORS.
 *
 * Every file is sent with "no-cache" and an ETag: the browser asks each time and gets a 304 while nothing changed. The
 * app's own service worker keeps the files on the phone and starts the app from them, and the build fingerprint in
 * sw.js makes a new build arrive on the next open. Large files are sent gzipped when the browser accepts it.
 *
 * Outside the "web" middleware group on purpose: a file of the app needs no session, cookie or company.
 */
class ImsWebAppController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        // Built by hand: Laravel's URL generator (redirect()->to()) drops a trailing "/", which would point back here.
        return new RedirectResponse('/zamzam-one/'.($query ? '?'.$query : ''), 301);
    }

    public function show(Request $request, ImsWebReleaseService $releases, string $path = ''): Response
    {
        if (! $this->hostAllowed($request->getHost()) || ! Schema::hasTable('ims_web_releases')) {
            abort(404);
        }

        // "/zamzam-one" → "/zamzam-one/": the raw address, because Laravel's own path drops the trailing slash.
        if ($path === '' && ! str_ends_with($request->getPathInfo(), '/')) {
            return $this->redirect($request);
        }

        $release = ImsWebRelease::current();
        $file = $release ? $releases->file($release, $path) : null;

        if (! $release || ! $file) {
            return response(__('The ZamZam One web app is not available yet.'), 404, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $gzip = $file['gzip'] !== null && $this->acceptsGzip($request);
        $etag = '"'.$release->version.'-'.substr(md5($path === '' ? 'index.html' : $path), 0, 10).($gzip ? '-gz' : '').'"';

        $headers = [
            'Content-Type' => $file['type'],
            'Cache-Control' => 'no-cache',
            'ETag' => $etag,
            'Vary' => 'Accept-Encoding',
        ];

        if ($this->etagMatches($request, $etag)) {
            return response('', 304, $headers);
        }

        $response = new BinaryFileResponse($gzip ? $file['gzip'] : $file['path'], 200, $headers, false, null, false, false);

        if ($gzip) {
            $response->headers->set('Content-Encoding', 'gzip');
        }

        return $response;
    }

    /** IMS_WEB_APP_HOSTS (config ims.web_app_hosts): the hosts that serve the app; empty = every host of this server. */
    protected function hostAllowed(string $host): bool
    {
        $hosts = collect(explode(',', (string) config('ims.web_app_hosts')))
            ->map(fn (string $item): string => strtolower(trim($item)))
            ->filter();

        return $hosts->isEmpty() || $hosts->contains(strtolower($host));
    }

    protected function acceptsGzip(Request $request): bool
    {
        return (bool) preg_match('/\bgzip\b/i', (string) $request->headers->get('Accept-Encoding'));
    }

    protected function etagMatches(Request $request, string $etag): bool
    {
        $sent = (string) $request->headers->get('If-None-Match');

        if ($sent === '') {
            return false;
        }

        $tags = array_map(fn (string $tag): string => preg_replace('#^W/#', '', trim($tag)), explode(',', $sent));

        return in_array($etag, $tags, true) || in_array('*', $tags, true);
    }
}
