<?php

namespace App\Http\Middleware;

use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The reseller panel API's signed-out calls answer only while the company's reseller module is on. */
class RequireResellerModule
{
    public function __construct(protected CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->context->company()?->reseller_module_enabled
            ? $next($request)
            : response()->json(['ok' => false, 'error' => 'reseller_module_disabled'], 403);
    }
}
