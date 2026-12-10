<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\InvestorPortalAccountService;
use App\Support\AppUsername;
use App\Support\ImsPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Profile and password change in the IMS Android app (docs/mobile-app/ARCHITECTURE.md C10).
 *
 * The details are read-only, as on the web (a change goes through the office).
 * The password change copies each side's web page exactly:
 *
 * - investor: the portal's Profile page — current password, ImsPassword rule,
 *   5 wrong guesses lock for 15 minutes (same limiter key), audit
 *   "investor_portal.password_changed";
 * - staff: Filament's own EditProfile page of the admin panel — current password,
 *   Password::default(), 5 tries a minute (same limiter key); User::booted audits it.
 *
 * A new password signs every phone out (User / InvestorPortalAccount hooks), so
 * this phone gets a fresh token in the answer and stays signed in.
 */
class ProfileController extends Controller
{
    /** Wrong current-password guesses per investor account before a 15-minute lock (portal Profile). */
    protected const INVESTOR_ATTEMPTS = 5;

    /** Staff tries per minute (Filament EditProfile). */
    protected const STAFF_ATTEMPTS = 5;

    public function __construct(
        protected InvestorPortalAccountService $accounts,
        protected AuditLogService $audit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mobile_app_user');

        if ($user instanceof User) {
            return response()->json(['ok' => true, 'profile' => [
                'name' => (string) $user->name,
                'role' => MobileAppToken::SIDE_OFFICE,
                'is_owner' => $user->isSuperAdmin(),
                'erp_role' => $user->effectiveRole(),
                'phone' => null,
                'email' => $user->email,
                'username' => $user->username,
                'has_photo' => filled($user->avatar_path),
            ]]);
        }

        /** @var InvestorPortalAccount $account */
        $account = $request->attributes->get('mobile_app_account');
        $investor = $account->isInvestor() ? $account->investor : null;
        $partner = $account->isChannelPartner() ? $account->channelPartner : null;

        return response()->json(['ok' => true, 'profile' => [
            'name' => (string) $account->name,
            'role' => MobileAppToken::SIDE_INVESTOR,
            'phone' => $account->phone,
            'email' => $investor?->email ?? $partner?->email,
            'username' => $account->username,
            'has_photo' => filled($account->avatar_path),
        ]]);
    }

    /** Sets or clears the username used to sign in (owner request 2026-12-09); the current password confirms it. */
    public function setUsername(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mobile_app_user');
        $owner = $user instanceof User ? $user : $request->attributes->get('mobile_app_account');

        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:30'],
            'current_password' => ['required', 'string', 'max:190'],
        ]);

        $key = 'app-username:'.$owner::class.':'.$owner->getKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['current_password' => __('Too many attempts. Please try again later.')]);
        }

        if (! Hash::check((string) $data['current_password'], (string) $owner->password)) {
            RateLimiter::hit($key, 15 * 60);

            throw ValidationException::withMessages(['current_password' => __('Your current password is incorrect.')]);
        }

        RateLimiter::clear($key);

        $name = filled($data['username'] ?? null) ? AppUsername::normalize((string) $data['username']) : null;

        if ($name !== null && ! AppUsername::isValid($name)) {
            throw ValidationException::withMessages(['username' => __('Use 3 to 30 letters, digits, dots, dashes or underscores, with at least one letter.')]);
        }

        if ($name !== null && ! AppUsername::isFree($name, $owner)) {
            throw ValidationException::withMessages(['username' => __('This username is already taken.')]);
        }

        $owner->forceFill(['username' => $name])->saveQuietly();
        $this->audit->record('mobile_app.username_changed', $owner, null, ['username' => $name]);

        return response()->json(['ok' => true, 'username' => $name, 'message' => $name === null ? __('Your username was removed.') : __('Your username is saved.')]);
    }

    /** The person's own picture, or 404. Private: only the signed-in owner can fetch it. */
    public function photo(Request $request): StreamedResponse|JsonResponse
    {
        $owner = $this->owner($request);
        $path = (string) $owner->avatar_path;

        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            return response()->json(['ok' => false, 'error' => 'no_photo'], 404);
        }

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    /** Sets the picture (jpg, png or webp, 3 MB at most; the app sends a 512 px JPEG). */
    public function setPhoto(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);

        $owner = $this->owner($request);
        $file = $request->file('photo');
        $name = 'mobile-avatars/'.($owner instanceof User ? 'u' : 'i').$owner->getKey().'-'.Str::random(24).'.'.($file->extension() ?: 'jpg');
        Storage::disk('local')->putFileAs('mobile-avatars', $file, basename($name));

        $old = (string) $owner->avatar_path;
        $owner->forceFill(['avatar_path' => $name])->saveQuietly();

        if ($old !== '') {
            Storage::disk('local')->delete($old);
        }

        $this->audit->record('mobile_app.photo_changed', $owner);

        return response()->json(['ok' => true, 'message' => __('Your picture is saved.')]);
    }

    public function removePhoto(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        $old = (string) $owner->avatar_path;

        $owner->forceFill(['avatar_path' => null])->saveQuietly();

        if ($old !== '') {
            Storage::disk('local')->delete($old);
        }

        $this->audit->record('mobile_app.photo_removed', $owner);

        return response()->json(['ok' => true, 'message' => __('Your picture was removed.')]);
    }

    protected function owner(Request $request): User|InvestorPortalAccount
    {
        $user = $request->attributes->get('mobile_app_user');

        return $user instanceof User ? $user : $request->attributes->get('mobile_app_account');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->attributes->get('mobile_app_user');
        /** @var MobileAppToken $token */
        $token = $request->attributes->get('mobile_app_token');

        if ($user instanceof User) {
            $this->changeStaffPassword($request, $user);
            $owner = $user;
        } else {
            /** @var InvestorPortalAccount $owner */
            $owner = $request->attributes->get('mobile_app_account');
            $this->changeInvestorPassword($request, $owner);
        }

        // The new password has signed every phone out, this one too: give this phone a new token.
        [, $plain] = MobileAppToken::issue($owner->fresh(), $token->device_name, $request->ip());

        return response()->json([
            'ok' => true,
            'token' => $plain,
            'message' => __('Your password has been changed.'),
        ]);
    }

    protected function changeInvestorPassword(Request $request, InvestorPortalAccount $account): void
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190', ImsPassword::rule(), 'confirmed'],
        ]);

        $key = 'investor-portal-password:'.$account->getKey();

        if (RateLimiter::tooManyAttempts($key, self::INVESTOR_ATTEMPTS)) {
            throw ValidationException::withMessages(['current_password' => __('Too many attempts. Please try again later.')]);
        }

        if (! Hash::check((string) $data['current_password'], (string) $account->password)) {
            RateLimiter::hit($key, 15 * 60);

            throw ValidationException::withMessages(['current_password' => __('Your current password is incorrect.')]);
        }

        RateLimiter::clear($key);

        $this->accounts->updatePassword($account, (string) $data['password']);
        $this->audit->record('investor_portal.password_changed', $account);
    }

    protected function changeStaffPassword(Request $request, User $user): void
    {
        $key = 'filament-edit-profile:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::STAFF_ATTEMPTS)) {
            throw ValidationException::withMessages(['current_password' => __('Too many attempts. Please try again later.')]);
        }

        RateLimiter::hit($key);

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190', Password::default(), 'confirmed'],
        ]);

        if (! Hash::check((string) $data['current_password'], (string) $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('Your current password is incorrect.')]);
        }

        // The "hashed" cast stores the hash; User::booted records the change and signs the phones out.
        $user->forceFill(['password' => (string) $data['password']])->save();
    }
}
