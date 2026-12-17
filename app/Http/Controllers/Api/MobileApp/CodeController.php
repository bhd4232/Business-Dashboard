<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Services\CompanyContext;
use App\Services\InvestorBusinessSwitchService;
use App\Services\InvestorPortalAccountService;
use App\Support\ImsPassword;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * One-time codes in the IMS Android app (docs/mobile-app/ARCHITECTURE.md C4, C5),
 * for investors only, exactly as the investor portal's Login and ForgotPassword
 * pages do it:
 *
 * - sign in with a 6-digit SMS code instead of the password;
 * - "Forgot password?": a reset code by SMS or by e-mail, then a new password.
 *
 * The app is not tied to one company's address, so the account is looked for
 * in every company whose investor portal is on, lowest id first (the same
 * order as the app's password sign-in). Only an account that may enter its
 * company's portal counts. "Send code" answers the same whether or not the
 * phone or e-mail matched, and the code store, its lifetime, the five-tries
 * limit and the password rule are the web's own (InvestorPortalAccountService).
 * Staff never use these: their sign-in is e-mail + password + authenticator.
 */
class CodeController extends Controller
{
    public const BY_SMS = 'sms';

    public const BY_EMAIL = 'email';

    public function __construct(
        protected InvestorPortalAccountService $accounts,
        protected InvestorBusinessSwitchService $switches,
        protected CompanyContext $context,
    ) {}

    /** Which ways of getting a code work at all, so the app only offers those. */
    public function options(): JsonResponse
    {
        $companies = $this->portalCompanies();

        return response()->json([
            'ok' => true,
            'sms' => $companies->contains(fn (Company $company): bool => $this->accounts->smsAvailable($company)),
            'email' => $companies->contains(fn (Company $company): bool => $this->accounts->emailAvailable($company)),
        ]);
    }

    /** Sign-in step 1: send a code by SMS to the phone. */
    public function sendSignInCode(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);
        $phone = trim($data['phone']);
        $account = $this->locate(self::BY_SMS, $phone);

        if ($account === null && ! $this->anyCompanyOffers(self::BY_SMS)) {
            return $this->unavailable(__('Sign-in by SMS code is not available right now. Please use your password.'));
        }

        if ($account) {
            $this->inCompanyOf($account, fn () => $this->accounts->sendCode($account, 'login'));
        }

        return $this->sent(__('If an investor portal account uses that phone number, a sign-in code has been sent by SMS.'), self::BY_SMS);
    }

    /** Sign-in step 2: the code opens the app. */
    public function signInWithCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'code' => ['required', 'string', 'max:10'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $account = $this->locate(self::BY_SMS, trim($data['phone']));
        $valid = $account !== null
            && $this->inCompanyOf($account, fn (): bool => $this->accounts->verifyCode($account, (string) $data['code']));

        if (! $valid) {
            return $this->wrongCode();
        }

        return $this->signIn($request, $account->fresh(), 'code', $data['device_name'] ?? null);
    }

    /** Forgot password step 1: a reset code by SMS (phone) or by e-mail. */
    public function sendResetCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'by' => ['required', 'in:'.self::BY_SMS.','.self::BY_EMAIL],
            'contact' => ['required', 'string', 'max:255'],
        ]);

        $by = $data['by'];
        $contact = $this->contact($by, $data['contact']);

        if (! $this->anyCompanyOffers(self::BY_SMS) && ! $this->anyCompanyOffers(self::BY_EMAIL)) {
            return $this->unavailable(__('Password reset by SMS or e-mail is not available right now. Please contact the company office to get back into your account.'));
        }

        $account = $this->locate($by, $contact);

        if ($account) {
            $this->inCompanyOf($account, fn () => $by === self::BY_EMAIL
                ? $this->accounts->sendResetCodeByEmail($account)
                : $this->accounts->sendCode($account, 'reset'));
        }

        // Same reply whether or not the phone or e-mail matched an account.
        return $this->sent($by === self::BY_EMAIL
            ? __('If an investor portal account uses that e-mail address, a reset code has been sent by e-mail.')
            : __('If an investor portal account uses that phone number, a reset code has been sent by SMS.'), $by);
    }

    /** Forgot password step 2: code + new password, then the app is signed in (as on the web). */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'by' => ['required', 'in:'.self::BY_SMS.','.self::BY_EMAIL],
            'contact' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10'],
            'password' => ['required', 'string', 'max:190', ImsPassword::rule(), 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $account = $this->locate($data['by'], $this->contact($data['by'], $data['contact']));
        $reset = $account !== null
            && $this->inCompanyOf($account, fn (): bool => $this->accounts->resetPassword($account, (string) $data['code'], (string) $data['password']));

        if (! $reset) {
            return $this->wrongCode();
        }

        // The new password has already signed every earlier app session out (InvestorPortalAccount::booted).
        return $this->signIn($request, $account->fresh(), 'reset', $data['device_name'] ?? null, __('Your password has been reset.'));
    }

    protected function signIn(Request $request, InvestorPortalAccount $account, string $method, ?string $device, ?string $message = null): JsonResponse
    {
        $company = $this->switches->usableCompanyFor($account);

        if ($company === null) {
            // A pending application, or a business that has nothing to show yet: the web portal handles these.
            return response()->json([
                'ok' => false,
                'error' => 'refused',
                'message' => __('Your account cannot open the app yet. Please sign in on the investor website.'),
            ], 422);
        }

        $this->context->within($company, fn () => $this->accounts->recordLogin($account, $request->ip(), 'mobile_app_'.$method));
        [, $plain] = MobileAppToken::issue($account, $device, $request->ip());

        return response()->json(array_filter([
            'ok' => true,
            'token' => $plain,
            'message' => $message,
            'user' => ['id' => (int) $account->getKey(), 'name' => (string) $account->name, 'role' => MobileAppToken::SIDE_INVESTOR],
        ], fn ($value): bool => $value !== null));
    }

    /** The account this phone or e-mail opens, in the first company (lowest id) whose portal it may enter. */
    protected function locate(string $by, string $contact): ?InvestorPortalAccount
    {
        if ($contact === '') {
            return null;
        }

        $panel = Filament::getPanel('investor');

        foreach ($this->portalCompanies() as $company) {
            $account = $this->context->within($company, function () use ($by, $contact, $panel, $company): ?InvestorPortalAccount {
                if (! ($by === self::BY_EMAIL ? $this->accounts->emailAvailable($company) : $this->accounts->smsAvailable($company))) {
                    return null;
                }

                $account = $by === self::BY_EMAIL ? $this->accounts->findByEmail($contact) : $this->accounts->findByPhone($contact);

                return $account instanceof InvestorPortalAccount && $account->canAccessPanel($panel) ? $account : null;
            });

            if ($account) {
                return $account;
            }
        }

        return null;
    }

    /** @return Collection<int, Company> */
    protected function portalCompanies(): Collection
    {
        return Company::query()->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (Company $company): bool => $company->investorPortalIsOn())
            ->values();
    }

    protected function anyCompanyOffers(string $by): bool
    {
        return $this->portalCompanies()->contains(fn (Company $company): bool => $by === self::BY_EMAIL
            ? $this->accounts->emailAvailable($company)
            : $this->accounts->smsAvailable($company));
    }

    protected function inCompanyOf(InvestorPortalAccount $account, callable $callback): mixed
    {
        $company = Company::query()->whereKey($account->company_id)->where('is_active', true)->first();

        return $company ? $this->context->within($company, $callback) : false;
    }

    protected function contact(string $by, string $contact): string
    {
        return $by === self::BY_EMAIL ? mb_strtolower(trim($contact)) : trim($contact);
    }

    protected function sent(string $message, string $by): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'message' => $message,
            // How long the code lives, for the app's "send again" timer.
            'valid_minutes' => $by === self::BY_EMAIL ? InvestorPortalAccountService::EMAIL_CODE_VALID_MINUTES : InvestorPortalAccountService::CODE_VALID_MINUTES,
        ]);
    }

    protected function wrongCode(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => 'code_invalid',
            'message' => __('That code is invalid or has expired. Please request a new one.'),
        ], 422);
    }

    protected function unavailable(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'unavailable', 'message' => $message], 422);
    }
}
