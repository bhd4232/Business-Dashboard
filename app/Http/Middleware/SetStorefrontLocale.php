<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Bangla / English switch of the Blade storefront and every reseller store (owner decision 2026-12-20, design
 * item 9; docs/storefront-redesign/DESIGN.md §0). A visitor picks a language with "?lang=bn" or "?lang=en"; the choice
 * is kept in a cookie for a year, so the pages that follow stay in that language. A visitor who never used the switch
 * gets the app's default language, as before. Applied only to the storefront's own route groups (routes/web.php).
 */
class SetStorefrontLocale
{
    public const COOKIE = 'storefront_locale';

    public const LOCALES = ['en', 'bn'];

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query('lang');

        if (is_string($asked) && in_array($asked, self::LOCALES, true)) {
            $locale = $asked;
            Cookie::queue(Cookie::make(self::COOKIE, $locale, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
        } else {
            $stored = $request->cookie(self::COOKIE);
            $locale = is_string($stored) && in_array($stored, self::LOCALES, true) ? $stored : null;
        }

        if ($locale !== null) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }
}
