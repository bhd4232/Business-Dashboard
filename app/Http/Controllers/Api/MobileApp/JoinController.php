<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Onboarding\InviteService;
use App\Ims\Onboarding\OtpService;
use App\Models\Company;
use App\Models\InvestorInvite;
use App\Models\MobileAppToken;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use App\Support\ImsPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Joining with an office invite from the app (docs/mobile-app/ARCHITECTURE.md C6).
 *
 * The same three steps and the same services as the web's JoinWithInvite page:
 * (1) a 6-digit code to the invited phone or e-mail (OtpService), (2) the code,
 * (3) the details, nominees and a password (InviteService::complete). The app only
 * knows the link's token; the invite (hash lookup) says which company it is for.
 * A wrong, used, expired or switched-off link all get the same answer.
 *
 * The proof that step 2 passed is a random string kept in the cache for 30 minutes
 * and bound to that one invite, like the web's session flag.
 */
class JoinController extends Controller
{
    protected const PROOF_MINUTES = 30;

    public function __construct(
        protected InviteService $invites,
        protected OtpService $otp,
        protected CompanyContext $context,
        protected InvestorPortalAccountService $accounts,
    ) {}

    public function info(Request $request): JsonResponse
    {
        return $this->withInvite($request, function (InvestorInvite $invite, Company $company): JsonResponse {
            return response()->json([
                'ok' => true,
                'company' => (string) $company->name,
                'name' => $invite->name,
                'contact_type' => $invite->contact_type,
                'contact_masked' => $this->masked($invite),
                'phone' => $invite->contact_type === 'phone' ? $invite->contact : null,
                'email' => $invite->contact_type === 'email' ? $invite->contact : null,
            ]);
        });
    }

    public function sendCode(Request $request): JsonResponse
    {
        return $this->withInvite($request, function (InvestorInvite $invite, Company $company): JsonResponse {
            if (! $this->otp->send($company, $invite->contact, $invite->contact_type)) {
                return response()->json(['ok' => false, 'error' => 'code_not_sent', 'message' => __('The code could not be sent now. Please try again later or ask the office.')], 422);
            }

            return response()->json(['ok' => true, 'contact_masked' => $this->masked($invite)]);
        });
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        return $this->withInvite($request, function (InvestorInvite $invite, Company $company) use ($data): JsonResponse {
            if (! $this->otp->verify($company, $invite->contact, (string) $data['code'])) {
                return response()->json(['ok' => false, 'error' => 'code_invalid', 'message' => __('That code is not right or has expired.')], 422);
            }

            $proof = Str::random(48);
            Cache::put($this->proofKey($invite, $proof), true, now()->addMinutes(self::PROOF_MINUTES));

            return response()->json(['ok' => true, 'proof' => $proof]);
        });
    }

    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'proof' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString()],
            'nid_number' => ['required', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'password' => ['required', 'string', 'max:190', ImsPassword::rule(), 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'nominees' => ['nullable', 'array', 'max:10'],
            'nominees.*.name' => ['nullable', 'string', 'max:255'],
            'nominees.*.relation' => ['nullable', 'string', 'max:100'],
            'nominees.*.phone' => ['nullable', 'string', 'max:30'],
            'nominees.*.nid' => ['nullable', 'string', 'max:40'],
            'nominees.*.address' => ['nullable', 'string', 'max:500'],
            'nominees.*.share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        return $this->withInvite($request, function (InvestorInvite $invite, Company $company) use ($data, $request): JsonResponse {
            $key = $this->proofKey($invite, (string) $data['proof']);

            if (! Cache::get($key)) {
                return response()->json(['ok' => false, 'error' => 'code_required', 'message' => __('Please confirm the code we sent you first.')], 422);
            }

            // The invited phone or e-mail is fixed, as on the web form (disabled field).
            if ($invite->contact_type === 'phone') {
                $data['phone'] = $invite->contact;
            } else {
                $data['email'] = $invite->contact;
            }

            $account = $this->invites->complete($invite, $data);
            Cache::forget($key);
            $this->accounts->recordLogin($account, $request->ip(), 'invite');
            [, $plain] = MobileAppToken::issue($account, $data['device_name'] ?? null, $request->ip());

            return response()->json([
                'ok' => true,
                'token' => $plain,
                'user' => ['id' => (int) $account->getKey(), 'name' => (string) $account->name, 'role' => MobileAppToken::SIDE_INVESTOR],
            ]);
        });
    }

    /** Runs $next with the invite of the link, in its own company; the same plain answer for any bad link. */
    protected function withInvite(Request $request, callable $next): JsonResponse
    {
        $token = trim((string) $request->input('token', ''));
        $invite = $token === '' ? null : InvestorInvite::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
        $company = $invite ? Company::query()->whereKey($invite->company_id)->where('is_active', true)->first() : null;
        $usable = $company && $company->imsIsLive() ? $this->invites->findUsable($company, $token) : null;

        if (! $usable) {
            return response()->json(['ok' => false, 'error' => 'invite_invalid', 'message' => __('This invite link is not valid any more. Please ask the office for a new one.')], 404);
        }

        return $this->context->within($company, fn () => $next($usable, $company));
    }

    protected function proofKey(InvestorInvite $invite, string $proof): string
    {
        return 'app-join-proof:'.$invite->getKey().':'.hash('sha256', $proof);
    }

    protected function masked(InvestorInvite $invite): string
    {
        if ($invite->contact_type === 'email') {
            [$user, $domain] = array_pad(explode('@', $invite->contact, 2), 2, '');

            return mb_substr($user, 0, 2).'•••@'.$domain;
        }

        return substr($invite->contact, 0, 3).'•••••'.substr($invite->contact, -3);
    }
}
