<?php

namespace App\Http\Middleware;

use App\Models\SupplierImportToken;
use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token issued by the one-time pairing code. Sets the ERP company
 * context exactly like the website API key does, but only opens the
 * purchase-import endpoints.
 */
class AuthenticateSupplierImportToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (blank($plain) || ! ($token = SupplierImportToken::findByPlainToken($plain))) {
            return response()->json(['message' => 'Pair the extension with a current code first.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        app(CompanyContext::class)->set($token->company);

        $request->attributes->set('supplier_import_token', $token);

        return $next($request);
    }
}
