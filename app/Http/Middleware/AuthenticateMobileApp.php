<?php

namespace App\Http\Middleware;

use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\InvestorBusinessSwitchService;
use App\Services\MobileAppStaffAccess;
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
 *
 * A Manager-portal user (a Trade-only role, MobileAppStaffAccess::isManager(),
 * docs/mobile-app/MANAGER-PORTAL-PLAN.md §2) gets 403 on every office route
 * outside office/trade/*: the other office endpoints are not for them, even
 * where an endpoint's own check would let a "trade.*" permission through.
 */
class AuthenticateMobileApp
{
    public function __construct(
        protected CompanyContext $context,
        protected MobileAppStaffAccess $staffAccess,
        protected InvestorBusinessSwitchService $switches,
    ) {}

    public function handle(Request $request, Closure $next, ?string $side = null): Response
    {
        // The app sends its language (bn or en) in Accept-Language: labels and messages written
        // for this request (to-do lines, statuses, errors) come back in it, not always in English.
        $locale = strtolower(substr(trim((string) $request->header('Accept-Language')), 0, 2));

        if (in_array($locale, ['bn', 'en'], true)) {
            app()->setLocale($locale);
        }

        $token = MobileAppToken::findLive((string) $request->bearerToken());

        if (! $token) {
            return $this->unauthenticated();
        }

        if ($token->side === MobileAppToken::SIDE_OFFICE) {
            // Staff are not tied to a company scope (AdminLogin reads them the same way); a user in Trash never signs in.
            $user = User::query()->withoutGlobalScopes()->withoutTrashed()->find($token->user_id);

            if (! $user || ! $this->staffAccess->canSignIn($user)) {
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

        if ($side === MobileAppToken::SIDE_OFFICE
            && ! $request->is('api/v1/app/office/trade', 'api/v1/app/office/trade/*')
            && $this->staffAccess->isManager($request->attributes->get('mobile_app_user'))) {
            return response()->json(['ok' => false, 'error' => 'manager_portal_only', 'message' => __('This part of the app is not for your account.')], 403);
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
