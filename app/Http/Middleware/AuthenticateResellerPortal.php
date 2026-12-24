<?php

namespace App\Http\Middleware;

use App\Services\CompanyContext;
use App\Services\StorefrontCustomerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signed-in reseller behind a reseller panel API request. The login token
 * comes in the X-Customer-Token header; who it works for is decided on every
 * request (Customer::actingReseller()), so a rejected reseller or a switched
 * off staff login stops working at once. "owner" as the parameter keeps staff
 * logins out (money, prices).
 */
class AuthenticateResellerPortal
{
    public function __construct(
        protected StorefrontCustomerSession $session,
        protected CompanyContext $context,
    ) {}

    public function handle(Request $request, Closure $next, ?string $who = null): Response
    {
        if (! $this->context->company()?->reseller_module_enabled) {
            return response()->json(['ok' => false, 'error' => 'reseller_module_disabled'], 403);
        }

        $resolved = $this->session->resolve($request);
        $reseller = $resolved ? $resolved['customer']->actingReseller() : null;

        if (! $reseller) {
            return response()->json(['ok' => false, 'error' => 'reseller_unauthenticated'], 401);
        }

        $isStaff = $resolved['customer']->isResellerStaff();

        if ($who === 'owner' && $isStaff) {
            return response()->json(['ok' => false, 'error' => 'owner_only'], 403);
        }

        $request->attributes->set('reseller', $reseller);
        $request->attributes->set('reseller_login', $resolved['customer']);
        $request->attributes->set('reseller_is_staff', $isStaff);
        $request->attributes->set('storefront_customer_token', $resolved['token']);

        return $next($request);
    }
}
