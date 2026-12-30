<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\StorefrontCustomerActivity;
use App\Support\EmailFormat;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * A reseller's own details and password: the portal's Profile page and the StorX panel. The phone number is the
 * login and every record is tied to it, so it is never changed here. A new password needs the current one, and an
 * email already used by another login account is refused (the storefront's own profile rules).
 */
class ResellerProfileService
{
    /** Wrong current-password guesses allowed per login before a 15-minute lock. */
    public const PASSWORD_ATTEMPTS = 5;

    public function __construct(
        protected CustomerAccountService $accounts,
        protected StorefrontCustomerActivityService $activities,
    ) {}

    /** @return array{name: ?string, business_name: ?string, phone: ?string, email: ?string, sms: bool} */
    public function show(Customer $reseller): array
    {
        return [
            'name' => $reseller->name,
            'business_name' => $reseller->business_name,
            'phone' => $reseller->phone,
            'email' => $reseller->email,
            'sms' => ! $reseller->reseller_sms_off,
        ];
    }

    /** Null when the address may be used; otherwise what is wrong with it. */
    public function emailProblem(Customer $reseller, ?string $email): ?string
    {
        if (blank($email)) {
            return null;
        }

        if (! preg_match(EmailFormat::PATTERN, $email)) {
            return __(EmailFormat::MESSAGE);
        }

        return $email !== $reseller->email && ! $this->accounts->emailAvailable($email, $reseller->getKey())
            ? __('That email address is already in use by another account.')
            : null;
    }

    /**
     * @param  array{name: string, business_name?: ?string, email?: ?string, sms?: bool}  $data
     * @return list<string> the fields that changed
     */
    public function update(Customer $reseller, array $data, string $field = 'email'): array
    {
        $email = filled($data['email'] ?? null) ? trim((string) $data['email']) : null;

        if ($problem = $this->emailProblem($reseller, $email)) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        $profile = [
            'name' => trim($data['name']),
            'business_name' => filled($data['business_name'] ?? null) ? trim((string) $data['business_name']) : null,
            'reseller_sms_off' => ! ($data['sms'] ?? true),
            'email' => $email,
        ];
        $changed = collect($profile)->filter(fn ($value, string $key): bool => $reseller->getAttribute($key) !== $value)->keys()->values()->all();
        $reseller->update($profile);

        if ($changed !== []) {
            $this->activities->record($reseller, StorefrontCustomerActivity::TYPE_PROFILE_UPDATED, 'Profile updated', 'Your customer information was updated.', ['fields' => $changed]);
        }

        return $changed;
    }

    /**
     * A new password for the login itself, after its current one. A wrong current password is throttled per login, so a
     * hijacked session cannot be used to guess it. Other devices are signed out; $keepTokenId keeps this one.
     */
    public function changePassword(Customer $login, #[SensitiveParameter] string $current, #[SensitiveParameter] string $new, ?int $keepTokenId = null, string $field = 'current_password'): void
    {
        $key = 'reseller-portal-password:'.$login->getKey();

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_ATTEMPTS)) {
            throw ValidationException::withMessages([$field => __('Too many attempts. Please try again later.')]);
        }

        if (! Hash::check($current, (string) $login->password)) {
            RateLimiter::hit($key, 15 * 60);

            throw ValidationException::withMessages([$field => __('Your current password is incorrect.')]);
        }

        RateLimiter::clear($key);
        $this->accounts->updatePassword($login, $new, $keepTokenId);
        $this->activities->record($login, StorefrontCustomerActivity::TYPE_PASSWORD_CHANGED, 'Password changed', 'Your account password was changed successfully.');
    }
}
