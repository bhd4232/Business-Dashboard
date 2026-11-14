<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A staff account that was switched off is signed out on its next request.
 * The Filament panels already refuse such a user, but routes outside the
 * panels (order print, backup download, …) only ask for a signed-in user.
 */
class SignOutInactiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->user()?->is_active === false) {
            Auth::guard('web')->logout();

            abort(403);
        }

        return $next($request);
    }
}
