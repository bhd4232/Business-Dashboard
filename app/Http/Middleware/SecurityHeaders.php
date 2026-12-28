<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers for every response (storefront and admin alike).
 *
 * The Content-Security-Policy here deliberately has no script-src/style-src/
 * connect-src — see 09_DASHBOARD_WOOCOMMERCE_SECURITY_PLAN.md step 3.4: a
 * script policy can break the whole site (inline scripts, CDN-loaded
 * Alpine/Chart.js/pixel scripts) and needs its own carefully-tested pass.
 * It only sets directives that can't block a script: no framing by other
 * sites, no <base> hijacking, no plugins. A response that already set its own
 * policy (e.g. ConversationMediaController's sandbox) keeps it.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // The ZamZam One web app (/zamzam-one/) scans battery QR codes and papers with the camera (QrScanner.wasm.kt,
        // getUserMedia), so it may use the camera on this site itself; every other page still may not.
        $camera = $request->is('zamzam-one', 'zamzam-one/*') ? 'camera=(self)' : 'camera=()';
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), '.$camera);

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        }

        // Observation only (audit SEC-20): reports what a script-src policy
        // would block without blocking anything. Turn it into a real policy
        // only after the browser console shows no violations on live pages.
        if (! $response->headers->has('Content-Security-Policy-Report-Only')) {
            $response->headers->set('Content-Security-Policy-Report-Only', "script-src 'self' 'unsafe-inline' 'unsafe-eval' https:; object-src 'none'");
        }

        // Only on HTTPS. `includeSubDomains` stays off until the owner has
        // checked that every subdomain (company and reseller domains too)
        // serves HTTPS, then sets HSTS_INCLUDE_SUBDOMAINS=true (config/security.php).
        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000'.(config('security.hsts_include_subdomains') ? '; includeSubDomains' : ''),
            );
        }

        return $response;
    }
}
