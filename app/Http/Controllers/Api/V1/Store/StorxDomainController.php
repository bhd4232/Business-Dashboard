<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Services\CompanyContext;
use App\Support\ResellerOwnDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A reseller's own domain on StorX (docs/api/store-api.md "Own domains"). Off unless the company allows own domains;
 * only a domain the reseller saved, checked and still points at their StorX address is answered.
 */
class StorxDomainController extends Controller
{
    /** The StorX panel asks which store a host belongs to (StorX key; that key's company only). */
    public function byDomain(Request $request, string $host): JsonResponse
    {
        $reseller = ResellerOwnDomain::storxStore($host);
        $company = app(CompanyContext::class)->company();

        return $reseller && $company && (int) $reseller->company_id === (int) $company->getKey()
            ? response()->json(['data' => ['label' => $reseller->storx_label, 'domain' => $reseller->reseller_custom_domain]])
            : response()->json(['ok' => false, 'error' => 'store_not_found'], 404);
    }

    /**
     * The server's "may I get a certificate for this name?" question (Caddy on-demand TLS `ask`): 200 for a live own
     * domain of a StorX store, 404 for anything else, so nobody can make the server ask for certificates for any name.
     */
    public function tlsAsk(Request $request): Response
    {
        $domain = strtolower(trim((string) $request->query('domain')));
        $bare = str_starts_with($domain, 'www.') ? substr($domain, 4) : $domain;

        return response('', ResellerOwnDomain::storxStore($bare) ? 200 : 404);
    }
}
