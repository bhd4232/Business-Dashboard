<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\ResellerPricing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reseller's store behind /api/v1/stores/{label}/*. No session: the label in the address decides whose prices
 * apply for this one request (ResellerPricing) and who gets the credit for an order. An unknown label, another
 * company's, or a reseller who is no longer approved all answer the same 404.
 */
class ResolveStorxStore
{
    public function __construct(protected CompanyContext $context, protected ResellerPricing $pricing) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->context->company();
        $reseller = $company?->reseller_module_enabled && $company->storefrontSetting
            ? Customer::query()
                ->where('company_id', $company->getKey())
                ->where('storx_label', (string) $request->route('label'))
                ->where('reseller_status', 'approved')
                ->where('is_active', true)
                ->first()
            : null;

        if (! $reseller) {
            // The address the store corrected away from: StorX sends the visitor on to the new one.
            $moved = $company?->reseller_module_enabled && $company->storefrontSetting
                ? Customer::query()
                    ->where('company_id', $company->getKey())
                    ->where('storx_previous_label', (string) $request->route('label'))
                    ->whereNotNull('storx_label')
                    ->where('reseller_status', 'approved')
                    ->where('is_active', true)
                    ->value('storx_label')
                : null;

            return $moved
                ? response()->json(['ok' => false, 'error' => 'store_moved', 'label' => $moved], 404)
                : response()->json(['ok' => false, 'error' => 'store_not_found'], 404);
        }

        $request->attributes->set('store_reseller', $reseller);
        $this->pricing->activate($company, $reseller);

        try {
            return $next($request);
        } finally {
            $this->pricing->clear();
        }
    }
}
