<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Services\CustomerAccountService;
use App\Services\ResellerTeamService;
use App\Support\LoginClient;
use App\Support\LoginThrottled;
use App\Support\StorefrontApi\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reseller sign-in for the StorX panel: the same accounts, passwords and lockouts as the reseller portal. */
class AuthController extends ResellerApiController
{
    public function login(Request $request, CustomerAccountService $accounts): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
            'device_token' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $customer = $accounts->attemptLogin(Phone::identifier($data['identifier']), $data['password'], LoginClient::fromApiRequest($request));
        } catch (LoginThrottled $exception) {
            return response()->json(['ok' => false, 'error' => 'too_many_attempts', 'retry_after' => $exception->retryAfter], 429);
        }

        // As on the portal: only the right password learns that an application is still waiting or was turned down;
        // anyone else (an ordinary customer, a switched off login) gets the wrong-password answer.
        if ($customer?->is_active && $customer->reseller_status === 'pending' && ! $customer->isResellerStaff()) {
            return response()->json(['ok' => false, 'error' => 'application_pending'], 403);
        }

        // ERP main (2026-12-23): a turned-down applicant learns why, and may apply again (POST apply/again).
        if ($customer?->is_active && $customer->reseller_status === 'rejected' && ! $customer->isResellerStaff()) {
            return response()->json(['ok' => false, 'error' => 'application_rejected', 'reason' => filled($customer->reseller_rejection_reason) ? (string) $customer->reseller_rejection_reason : null], 403);
        }

        if (! $customer?->is_active || ! $customer->actingReseller()) {
            return response()->json(['ok' => false, 'error' => 'invalid_credentials'], 422);
        }

        return $this->signedIn($request, $customer, (bool) ($data['remember'] ?? false));
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Customer $login */
        $login = $request->attributes->get('reseller_login');
        $reseller = $this->reseller($request);

        return response()->json(['data' => [
            'name' => $login->name,
            'store_name' => $reseller->resellerStoreName(),
            'store_label' => $reseller->storx_label,
            'store_url' => $reseller->resellerStoreUrl(),
            'role' => $this->isStaff($request) ? 'staff' : 'owner',
            'unread' => $login->unreadNotifications()->count(),
            // Whether the Referral team page has something for the owner (the program is on, or they lead a team).
            'team' => ! $this->isStaff($request) && ($reseller->hasLeaderRate() || ResellerTeamService::enabledFor($reseller)),
        ]]);
    }

    /** Ends only the login this request was made with. */
    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('storefront_customer_token')?->delete();

        return response()->json(['ok' => true]);
    }
}
