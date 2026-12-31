<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerStaffEntryService;
use App\Services\StorefrontCustomerSession;
use App\Support\ResellerStaffPreview;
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

        // A login made by a staff member's "Open portal as reseller" link: what is recorded is theirs. A staff member
        // switched off or moved since stops being able to use it at once.
        if ($staffId = $resolved['token']->staff_user_id) {
            $staff = User::query()->find($staffId);

            if (! $staff || ! app(ResellerStaffEntryService::class)->mayOpen($staff, $reseller) || ! $staff->canAccessCompany((int) $reseller->company_id)) {
                return response()->json(['ok' => false, 'error' => 'reseller_unauthenticated'], 401);
            }

            $request->attributes->set(ResellerStaffPreview::REQUEST_KEY, [
                'reseller_id' => (int) $reseller->getKey(),
                'staff_user_id' => (int) $staff->getKey(),
                'staff_name' => (string) $staff->name,
            ]);
        }

        return $next($request);
    }
}
