<?php

namespace App\Support;

use App\Models\Customer;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * Where the reseller portal host's front page ("/") sends a visitor (owner request 2026-11-06):
 *   - signed in           -> the dashboard, for as long as the sign-in lasts;
 *   - signed in before, but signed out or the session ended -> the sign-in page;
 *   - never signed in here (a new visitor) -> the landing page.
 * "Signed in before" is a plain browser cookie set by every portal sign-in. It holds no account
 * data, only a flag; signing out never removes it, which is what makes a returning reseller land on
 * the sign-in page. "/portal/guide" is always the landing page, whoever opens it.
 */
class ResellerReturningVisitor
{
    public const COOKIE = 'reseller_portal_known';

    /** The cookie lives a year, renewed with every sign-in. */
    protected const MINUTES = 60 * 24 * 365;

    /** Mark this browser as one a reseller has signed in with. */
    public static function remember(?Request $request = null): void
    {
        $request ??= request();

        Cookie::queue(Cookie::make(self::COOKIE, '1', self::MINUTES, '/', null, $request->isSecure(), true, false, 'lax'));
    }

    /** The redirect for the front page, or null when this visitor should see the landing page. */
    public static function redirectFor(Request $request): ?RedirectResponse
    {
        return ModuleGuard::run('reseller-landing.returning', function () use ($request): ?RedirectResponse {
            $panel = Filament::getPanel('reseller');
            $user = Auth::guard('customer')->user();

            if ($user instanceof Customer && $user->canAccessPanel($panel)) {
                // A session that pre-dates the cookie still counts as a returning reseller from now on.
                self::remember($request);

                return redirect()->to($panel->getUrl());
            }

            return $request->cookie(self::COOKIE) === '1'
                ? redirect()->to($panel->getLoginUrl())
                : null;
        }, null);
    }
}
