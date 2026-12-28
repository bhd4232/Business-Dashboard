<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Customer;
use App\Models\StorefrontCustomerActivity;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\ResellerApplicationService;
use App\Services\StorefrontCustomerActivityService;
use App\Services\StorefrontNotificationService;
use App\Support\StorefrontApi\Phone;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Applying to become a reseller and "forgot password" for the StorX panel, by the reseller portal's own rules
 * (Filament\Reseller\Pages\Auth\Apply and ForgotPassword): a phone that already belongs to a customer is proven
 * with an SMS code first, and nobody can find out here who is a reseller.
 */
class AccountController extends ResellerApiController
{
    /** Wrong reset codes per phone number before a wait, and the wait. The same for numbers without an account. */
    protected const RESET_TRIES = 5;

    protected const RESET_WAIT_SECONDS = 15 * 60;

    public function __construct(
        protected CompanyContext $context,
        protected CustomerAccountService $accounts,
    ) {}

    /** The whole form each time; "code" is added once the phone has been sent one. */
    public function apply(Request $request, ResellerApplicationService $applications): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40', $this->phoneRule()],
            'business_name' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'password' => ['required', 'string', 'max:200', Password::default()],
            'code' => ['nullable', 'digits:6'],
        ]);
        $data['phone'] = Phone::normalize($data['phone']);

        return $this->once($request, 'apply', function () use ($data, $applications): array {
            $this->provePhone($data['phone'], $data['code'] ?? null);

            // Staff switched this reseller off: proving the phone neither switches them back on nor sets a password.
            $existing = $this->accounts->findByPhone($data['phone']);

            if ($existing?->isReseller() && ! $existing->is_active) {
                throw ValidationException::withMessages(['phone' => __('This reseller account is switched off. Please contact the store.')]);
            }

            // "approved": the owner of the number already was a reseller, and now has a new password.
            return ['status' => $applications->submit($data)->reseller_status];
        }, 'phone-'.sha1($data['phone']));
    }

    /** Texts a reset code. The answer is the same whether or not a reseller has that phone. */
    public function forgotPassword(Request $request, StorefrontNotificationService $notifications): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:40', $this->phoneRule()]]);
        $phone = Phone::normalize($data['phone']);

        if (! $notifications->smsConfigured($this->setting())) {
            return $this->fail('sms_unavailable', 422);
        }

        // One SMS a minute per number; the code already sent keeps working.
        RateLimiter::attempt($this->phoneKey('sms', $phone), 1, function () use ($phone): void {
            if ($customer = $this->findLogin($phone)) {
                $this->accounts->sendPasswordResetCode($this->context->company(), $this->setting(), $customer);
            }
        }, 60);

        return response()->json(['data' => ['expires_in_minutes' => CustomerAccountService::RESET_CODE_MINUTES]], 202);
    }

    public function resetPassword(Request $request, StorefrontCustomerActivityService $activities): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40', $this->phoneRule()],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'max:200', Password::default()],
        ]);
        $phone = Phone::normalize($data['phone']);
        $tries = $this->phoneKey('tries', $phone);

        if (RateLimiter::tooManyAttempts($tries, self::RESET_TRIES)) {
            return $this->fail('too_many_attempts', 429, ['retry_after' => RateLimiter::availableIn($tries)]);
        }

        $customer = $this->findLogin($phone);

        if (! $customer || ! $this->accounts->resetPassword($customer, $data['code'], $data['password'])) {
            RateLimiter::hit($tries, self::RESET_WAIT_SECONDS);

            return $this->fail('code_invalid', 422);
        }

        RateLimiter::clear($tries);
        $activities->record($customer, StorefrontCustomerActivity::TYPE_PASSWORD_RESET, 'Password reset', 'Your account password was reset from the reseller panel.');

        // An application that is still waiting has its new password, but nothing to sign in to yet.
        return $customer->actingReseller()
            ? $this->signedIn($request, $customer, false)
            : response()->json(['data' => ['status' => 'pending']]);
    }

    /** Stops with the answer the panel acts on, unless the number needs no code or the code is right. */
    protected function provePhone(string $phone, ?string $code): void
    {
        $answer = match ($this->accounts->applicationVerification($this->setting(), $phone)) {
            CustomerAccountService::VERIFY_NONE => null,
            CustomerAccountService::VERIFY_UNAVAILABLE => $this->fail('verification_unavailable', 422),
            default => match (true) {
                filled($code) => $this->accounts->verifyRegistrationCode($this->context->company(), $phone, $code) ? null : $this->fail('code_invalid', 422),
                $this->accounts->sendRegistrationCode($this->context->company(), $this->setting(), $phone) => response()->json([
                    'data' => ['status' => 'code_sent', 'expires_in_minutes' => CustomerAccountService::REGISTRATION_CODE_MINUTES],
                ], 202),
                default => $this->fail('sms_failed', 422),
            },
        };

        if ($answer) {
            throw new HttpResponseException($answer);
        }
    }

    /** A login that may use the panel, or an application still waiting: who the portal lets reset a password. */
    protected function findLogin(string $phone): ?Customer
    {
        $customer = $this->accounts->findRegisteredByPhone($phone);

        return $customer?->is_active && ($customer->reseller_status === 'pending' || $customer->actingReseller()) ? $customer : null;
    }

    protected function setting(): StorefrontSetting
    {
        return $this->context->company()->storefrontSetting ?? new StorefrontSetting;
    }

    protected function phoneKey(string $what, string $phone): string
    {
        return 'reseller-api:reset-'.$what.':'.$this->context->id().':'.sha1($phone);
    }

    protected function phoneRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (strlen((string) preg_replace('/\D+/', '', (string) $value)) < 10) {
                $fail(__('Enter a valid phone number.'));
            }
        };
    }
}
