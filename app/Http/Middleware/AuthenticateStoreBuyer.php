<?php

namespace App\Http\Middleware;

use App\Services\StorefrontCustomerSession;
use App\Services\StorxBuyerService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A buyer's pages on a reseller's store: the request must carry a login ("X-Customer-Token") made on that very store.
 * Runs after ResolveStorxStore.
 */
class AuthenticateStoreBuyer
{
    public function __construct(protected StorefrontCustomerSession $session, protected StorxBuyerService $buyers) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reseller = $request->attributes->get('store_reseller');

        if (! $this->buyers->accountsOn($reseller->company)) {
            return response()->json(['ok' => false, 'error' => 'not_offered'], 404);
        }

        $resolved = $this->session->resolve($request, (int) $reseller->getKey());

        if (! $resolved) {
            return response()->json(['ok' => false, 'error' => 'customer_unauthenticated'], 401);
        }

        $request->attributes->set('storefront_customer', $resolved['customer']);
        $request->attributes->set('storefront_customer_token', $resolved['token']);

        return $next($request);
    }
}
