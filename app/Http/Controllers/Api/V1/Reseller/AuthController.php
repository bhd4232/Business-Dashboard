<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Models\StorefrontCustomerToken;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\LoginGate;
use App\Support\LoginClient;
use App\Support\LoginThrottled;
use App\Support\StorefrontApi\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reseller sign-in for the StorX panel: the same accounts, passwords and lockouts as the reseller portal. */
class AuthController extends ResellerApiController
{
    public function login(Request $request, CustomerAccountService $accounts, CompanyContext $context, LoginGate $gate): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
            'device_token' => ['nullable', 'string', 'max:300'],
        ]);

        if (! $context->company()?->reseller_module_enabled) {
            return response()->json(['ok' => false, 'error' => 'reseller_module_disabled'], 403);
        }

        try {
            $customer = $accounts->attemptLogin(Phone::identifier($data['identifier']), $data['password'], LoginClient::fromApiRequest($request));
        } catch (LoginThrottled $exception) {
            return response()->json(['ok' => false, 'error' => 'too_many_attempts', 'retry_after' => $exception->retryAfter], 429);
        }

        // As on the portal: only the right password learns that an application is still waiting; anyone else
        // (an ordinary customer, a rejected or switched off login) gets the wrong-password answer.
        if ($customer?->is_active && $customer->reseller_status === 'pending' && ! $customer->isResellerStaff()) {
            return response()->json(['ok' => false, 'error' => 'application_pending'], 403);
        }

        if (! $customer?->is_active || ! $customer->actingReseller()) {
            return response()->json(['ok' => false, 'error' => 'invalid_credentials'], 422);
        }

        [$row, $token] = StorefrontCustomerToken::issue(
            $customer,
            (bool) ($data['remember'] ?? false),
            is_string($request->input('client_user_agent')) ? $request->input('client_user_agent') : null,
        );

        return response()->json(['data' => [
            'token' => $token,
            'expires_at' => $row->expires_at->toIso8601String(),
            'device_token' => $gate->enabled() ? $gate->issueDeviceToken(LoginGate::SURFACE_CUSTOMER, $context->id(), $customer) : null,
        ]]);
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
        ]]);
    }

    /** Ends only the login this request was made with. */
    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('storefront_customer_token')?->delete();

        return response()->json(['ok' => true]);
    }
}
