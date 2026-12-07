<?php

namespace App\Http\Middleware;

use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ImsOfficeCompanies;
use App\Services\InvestorBusinessSwitchService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The IMS Android app's Bearer token (docs/mobile-app/TRD.md §2). On every
 * request it checks again that the owner may still sign in — the same rules
 * as the web: an office user needs an active account and at least one
 * company they may open in the IMS office; an investor needs an active
 * account in a business whose portal is on. Otherwise the token is deleted
 * and the app is sent back to the sign-in screen (401).
 *
 * The office side leaves CompanyContext closed (none): its figures are read
 * company by company inside CompanyContext::within(). The investor side opens
 * the account's own company, as the portal does.
 *
 * Route parameter: the side the route belongs to ("office" or "investor");
 * a token of the other side gets 403.
 */
class AuthenticateMobileApp
{
    public function __construct(
        protected CompanyContext $context,
        protected ImsOfficeCompanies $officeCompanies,
        protected InvestorBusinessSwitchService $switches,
    ) {}

    public function handle(Request $request, Closure $next, ?string $side = null): Response
    {
        $token = MobileAppToken::findLive((string) $request->bearerToken());

        if (! $token) {
            return $this->unauthenticated();
        }

        if ($token->side === MobileAppToken::SIDE_OFFICE) {
            // Staff are not tied to a company scope (AdminLogin reads them the same way); a user in Trash never signs in.
            $user = User::query()->withoutGlobalScopes()->withoutTrashed()->find($token->user_id);

            if (! $user || $user->is_active === false || $this->officeCompanies->for($user)->isEmpty()) {
                $token->delete();

                return $this->unauthenticated();
            }

            $this->context->none();
            // For this request only (no session): the audit log and the services name the person who acted.
            auth()->setUser($user);
            $request->attributes->set('mobile_app_user', $user);
        } else {
            $account = InvestorPortalAccount::query()->withoutGlobalScopes()->find($token->investor_portal_account_id);
            $company = $account ? $this->switches->usableCompanyFor($account) : null;

            if (! $account || ! $company) {
                $token->delete();

                return $this->unauthenticated();
            }

            $this->context->set($company);
            $request->attributes->set('mobile_app_account', $account);
        }

        if ($side !== null && $side !== $token->side) {
            return response()->json(['ok' => false, 'error' => 'wrong_side', 'message' => __('This part of the app is not for your account.')], 403);
        }

        $token->touchUse($request->ip());
        $request->attributes->set('mobile_app_token', $token);

        return $next($request);
    }

    protected function unauthenticated(): Response
    {
        return response()->json([
            'ok' => false,
            'error' => 'unauthenticated',
            'message' => __('Please sign in again.'),
        ], 401);
    }
}
