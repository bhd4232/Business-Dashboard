<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The ERP admin's language (ⓘ plan Phase 4.0 / i18n plan Phase 7.1). English
 * stays the default; a person who switches to বাংলা keeps it for this browser
 * session. Same approach as the Trade, Reseller, IMS Office and Investor panels.
 */
class SetAdminLocale
{
    public const SESSION_KEY = 'admin_locale';

    public const LOCALES = ['en', 'bn'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (in_array($locale, self::LOCALES, true)) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }
}
