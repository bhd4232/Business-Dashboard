<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\InvestorBusinessSwitchService;
use App\Services\InvestorPortalAccountService;
use App\Services\LoginGate;
use App\Services\MobileAppStaffAccess;
use App\Services\QuotationPortalCompanies;
use App\Support\AppUsername;
use App\Support\LoginClient;
use App\Support\LoginThrottled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Sign-in of the IMS Android app (docs/mobile-app/TRD.md §2). One screen for
 * everyone: an e-mail address signs a staff member in to the office side, a
 * phone number signs an investor in to the investor side. Both go through
 * LoginGate exactly like the web sign-ins (AdminLogin, investor Login), and
 * staff with two-factor sign-in must give their authenticator code too.
 *
 * A CAPTCHA challenge cannot be solved in the app: the app is told to wait
 * (429 with retry_after) instead.
 */
class AuthController extends Controller
{
    public function __construct(
        protected LoginGate $gate,
        protected MobileAppStaffAccess $staffAccess,
        protected InvestorBusinessSwitchService $switches,
        protected InvestorPortalAccountService $accounts,
        protected AuditLogService $audit,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
            'code' => ['nullable', 'string', 'max:12'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $login = trim($data['login']);

        // One field: an e-mail address (staff), a phone number (investor) or a username (either side).
        if (! str_contains($login, '@') && AppUsername::looksLikeUsername($login)) {
            $name = AppUsername::normalize($login);

            if ($user = User::query()->withoutGlobalScopes()->withoutTrashed()->where('username', $name)->first()) {
                return $this->staffLogin($request, (string) $user->email, $data);
            }

            if ($account = InvestorPortalAccount::query()->withoutGlobalScopes()->where('username', $name)->first()) {
                return $this->investorLogin($request, (string) $account->phone, $data);
            }
        }

        return str_contains($login, '@')
            ? $this->staffLogin($request, $login, $data)
            : $this->investorLogin($request, $login, $data);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('mobile_app_token')?->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mobile_app_user');

        if ($user instanceof User) {
            return response()->json(['ok' => true, 'user' => $this->officePayload($user)]);
        }

        return response()->json(['ok' => true, 'user' => $this->investorPayload($request->attributes->get('mobile_app_account'))]);
    }

    /** @param  array<string, mixed>  $data */
    protected function staffLogin(Request $request, string $email, array $data): JsonResponse
    {
        $user = User::query()->withoutGlobalScopes()->withoutTrashed()->where('email', $email)->first();
        $attempt = $this->gate->begin(LoginGate::SURFACE_ADMIN, null, $email, $user, $this->client($request));

        if ($attempt->isDenied()) {
            $this->gate->failed($attempt);

            return $this->failed();
        }

        if ($attempt->isBlocked()) {
            return $this->throttled(LoginThrottled::for($attempt, 'login'));
        }

        if (! $user) {
            $this->gate->spendHashTime((string) $data['password']);
        }

        if (! $user || $user->is_active === false || ! Hash::check((string) $data['password'], (string) $user->password)) {
            $this->gate->failed($attempt);

            return $this->failed();
        }

        // Two-factor sign-in, as on the web panels.
        $secret = $this->twoFactorSecret($user);

        if ($secret === null && config('security.staff_two_factor_required')) {
            return response()->json([
                'ok' => false,
                'error' => 'two_factor_setup_required',
                'message' => __('Set up two-factor sign-in on the website first, then sign in to the app.'),
            ], 403);
        }

        if ($secret !== null) {
            $code = preg_replace('/\D/', '', (string) ($data['code'] ?? ''));

            if ($code === '') {
                return response()->json([
                    'ok' => false,
                    'error' => 'two_factor_required',
                    'message' => __('Enter the 6-digit code from your authenticator app.'),
                ], 422);
            }

            if (! $this->verifyTwoFactor($secret, $code)) {
                $this->gate->failed($attempt);

                return response()->json([
                    'ok' => false,
                    'error' => 'two_factor_invalid',
                    'message' => __('That code is not right. Please try again.'),
                ], 422);
            }
        }

        $this->gate->succeeded($attempt);

        if (! $this->staffAccess->canSignIn($user)) {
            return response()->json([
                'ok' => false,
                'error' => 'no_office_access',
                'message' => __('Your account cannot open the IMS office. Ask the office to give you access.'),
            ], 403);
        }

        [, $plain] = MobileAppToken::issue($user, $data['device_name'] ?? null, $request->ip());
        $this->audit->record('mobile_app.signed_in', $user, null, ['side' => MobileAppToken::SIDE_OFFICE, 'device' => $data['device_name'] ?? null]);

        return response()->json([
            'ok' => true,
            'token' => $plain,
            'device_token' => $this->gate->issueDeviceToken(LoginGate::SURFACE_ADMIN, null, $user),
            'user' => $this->officePayload($user),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    protected function investorLogin(Request $request, string $phone, array $data): JsonResponse
    {
        try {
            $match = $this->switches->attemptCentralLogin($phone, (string) $data['password'], null, $this->client($request));
        } catch (LoginThrottled $exception) {
            return $this->throttled($exception);
        }

        if ($match === null) {
            return $this->failed();
        }

        /** @var InvestorPortalAccount $account */
        $account = $match['account'];
        // The account is saved inside its own business, as the portal's central sign-in does.
        app(CompanyContext::class)->within($match['company'], fn () => $this->accounts->recordLogin($account, $request->ip(), 'mobile_app'));
        [, $plain] = MobileAppToken::issue($account, $data['device_name'] ?? null, $request->ip());

        return response()->json([
            'ok' => true,
            'token' => $plain,
            // Sent back as X-Device-Token: this phone is then a known device (company null, as attemptCentralLogin judges it).
            'device_token' => $this->gate->issueDeviceToken(LoginGate::SURFACE_INVESTOR, null, $account),
            'user' => $this->investorPayload($account),
        ]);
    }

    /** @return array<string, mixed> */
    protected function officePayload(User $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'name' => (string) $user->name,
            'role' => MobileAppToken::SIDE_OFFICE,
            // Which side opens: "manager" (Trade-only role), "owner" (Super Admin) or "staff".
            // is_owner stays for older app builds.
            'portal' => $this->staffAccess->portalFor($user),
            'is_owner' => $this->staffAccess->isOwner($user),
            'erp_role' => $user->effectiveRole(),
            'has_ims_access' => $this->staffAccess->hasImsAccess($user),
            'permissions' => $this->staffAccess->permissionsFor($user),
            'companies' => $this->staffAccess->signInCompaniesFor($user)
                ->map(fn ($company): array => ['id' => (int) $company->getKey(), 'name' => (string) $company->name])
                ->values()->all(),
            // The companies whose quotations this person may open (Noor Solar quotations, NOOR-SOLAR-PORTAL-PLAN.md §2).
            'quotation_companies' => app(QuotationPortalCompanies::class)->for($user)
                ->map(fn ($company): array => ['id' => (int) $company->getKey(), 'name' => (string) $company->name])
                ->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function investorPayload(InvestorPortalAccount $account): array
    {
        return [
            'id' => (int) $account->getKey(),
            'name' => (string) $account->name,
            'role' => MobileAppToken::SIDE_INVESTOR,
        ];
    }

    /**
     * The phone talks to the ERP directly, so the address is the request's own;
     * the app may send back the device-trust token it got before.
     *
     * Every copy of the app sends the same User-Agent, so LoginGate saw all app
     * phones on one network as ONE client: a few wrong passwords from other
     * people made it refuse everybody's correct password (owner report
     * 2026-12-14). The app's random per-install id (X-App-Install) is added, so
     * each phone is judged on its own.
     */
    protected function client(Request $request): LoginClient
    {
        $deviceToken = $request->header('X-Device-Token');
        $install = preg_replace('/[^A-Za-z0-9-]/', '', (string) $request->header('X-App-Install'));
        $agent = trim((string) $request->userAgent()).($install !== '' ? ' install/'.mb_substr($install, 0, 64) : '');

        return new LoginClient(
            (string) $request->ip(),
            mb_substr($agent, 0, 255),
            mb_substr(trim((string) $request->header('Accept-Language')), 0, 255),
            is_string($deviceToken) && $deviceToken !== '' ? $deviceToken : null,
        );
    }

    protected function twoFactorSecret(User $user): ?string
    {
        try {
            $secret = $user->getAppAuthenticationSecret();
        } catch (Throwable) {
            return null;
        }

        return filled($secret) ? (string) $secret : null;
    }

    protected function verifyTwoFactor(string $secret, string $code): bool
    {
        try {
            return (bool) app(Google2FA::class)->verifyKey($secret, $code, 2);
        } catch (Throwable) {
            return false;
        }
    }

    protected function failed(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => 'invalid_credentials',
            'message' => __('Phone/email or password is wrong.'),
        ], 422);
    }

    protected function throttled(LoginThrottled $exception): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => 'too_many_attempts',
            'retry_after' => $exception->retryAfter,
            'message' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => $exception->retryAfter]),
        ], 429)->header('Retry-After', (string) $exception->retryAfter);
    }
}
