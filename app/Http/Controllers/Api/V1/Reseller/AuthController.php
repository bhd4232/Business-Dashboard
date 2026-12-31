<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Models\StorefrontCustomerToken;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\ResellerStaffEntryService;
use App\Services\ResellerTeamService;
use App\Support\LoginClient;
use App\Support\LoginThrottled;
use App\Support\ResellerStaffPreview;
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

    /**
     * The StorX end of "Open portal as reseller": the one-time token from the staff member's link (60 seconds, used
     * once, this company only) becomes a panel login as the reseller that carries the staff member, so what they do is
     * recorded under their name. Any other token gets "staff_link_expired" and signs nobody in.
     */
    public function staffEntry(Request $request, CompanyContext $context, ResellerStaffEntryService $entries): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        $company = $context->company();
        $entry = $company ? $entries->redeem($data['token'], $company) : null;
        $staff = $entry ? User::query()->find($entry['staff_user_id']) : null;

        if ($entry === null || $staff === null) {
            return $this->fail('staff_link_expired', 422);
        }

        // The panel opens for approved resellers only; an applicant is looked at in the dashboard.
        if (! $entry['reseller']->is_active || $entry['reseller']->actingReseller() === null) {
            return $this->fail('application_pending', 403);
        }

        [$row, $token] = StorefrontCustomerToken::issueForStaff(
            $entry['reseller'],
            $staff,
            is_string($request->input('client_user_agent')) ? $request->input('client_user_agent') : null,
        );

        $request->attributes->set(ResellerStaffPreview::REQUEST_KEY, ['reseller_id' => (int) $entry['reseller']->getKey(), 'staff_user_id' => (int) $staff->getKey(), 'staff_name' => (string) $staff->name]);
        app(AuditLogService::class)->record('reseller.portal_staff_entered', $entry['reseller'], null, ['staff_user_id' => $staff->getKey(), 'surface' => 'storx']);

        return response()->json(['data' => [
            'token' => $token,
            'expires_at' => $row->expires_at->toIso8601String(),
            'device_token' => null,
            'staff_name' => (string) $staff->name,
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
            // Signed in by a staff member's "Open portal as reseller" link: their name, for the strip that says so.
            'opened_by' => ResellerStaffPreview::fromApi()['staff_name'] ?? null,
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
