<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Customer;
use App\Services\ResellerPricing;
use App\Support\StorxShift;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after ResolveCompanyFromDomain on the /store/{resellerSlug}/... route
 * group -- a reseller's store always lives under their own company's
 * existing domain, so the company must already be resolved first. Sets
 * `storefront_reseller` on the request for the shared storefront
 * controllers (ProductIndexController, ProductShowController, CartController,
 * CheckoutController) to additively scope against, without duplicating them.
 */
class ResolveResellerFromSlug
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->attributes->get('storefront_company');

        abort_unless($company instanceof Company, 404);
        abort_unless($company->reseller_module_enabled, 404);

        $slug = $request->route('resellerSlug');

        // On a reseller's own subdomain the host already picked the store, so
        // /store/{slug} may only name that same reseller.
        $hostReseller = $request->attributes->get('storefront_reseller');
        abort_if($hostReseller instanceof Customer && $hostReseller->reseller_slug !== $slug, 404);

        $reseller = Customer::query()
            ->where('company_id', $company->getKey())
            ->where('reseller_slug', $slug)
            ->openStores()
            ->first();

        abort_unless($reseller, 404);

        // A reseller moved to StorX: their old "/store/<slug>" links lead to the StorX store.
        $page = (string) preg_replace('#^store/[^/]+/?#', '', trim($request->path(), '/'));

        if ($moved = StorxShift::oldStoreRedirect($request, $company, $reseller, $page)) {
            return $moved;
        }

        $request->attributes->set('storefront_reseller', $reseller);
        app(ResellerPricing::class)->remember($request->session(), $company, $reseller);

        return $next($request);
    }
}
