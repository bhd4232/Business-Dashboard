<?php

namespace App\Http\Middleware;

use App\Support\MailApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ZamZam Mail (the staff email Android app) shows only the email pages.
 *
 * When the request comes from that app (see App\Support\MailApp) and asks for
 * an admin page that is not an email page, the user goes back to the inbox
 * instead. Sign-in, the profile, the company switch, notification taps, push
 * registration and attachment downloads stay open — MailApp lists them.
 *
 * Only page loads (GET) are redirected; a guest falls through so the panel's
 * own sign-in redirect still runs. Every other browser and the ERP app are
 * left exactly as they were.
 */
class RestrictMailAppToEmailPages
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->isMethod('GET')
            && MailApp::isRequest($request)
            && $request->user() !== null
            && ! MailApp::allowsPath($request->path())
        ) {
            return redirect()->to(MailApp::homeUrl());
        }

        return $next($request);
    }
}
