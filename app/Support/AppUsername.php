<?php

namespace App\Support;

use App\Models\InvestorPortalAccount;
use App\Models\User;

/**
 * The optional username of the IMS app sign-in (owner request 2026-12-09).
 *
 * Lower-case letters, digits and . _ - only, 3-30 characters, starting with a
 * letter or digit and holding at least one letter, so it can never be mistaken
 * for a phone number or an e-mail address. One name belongs to one person:
 * it must be free in both the staff and the investor accounts.
 */
class AppUsername
{
    public const PATTERN = '/^(?=.*[a-z])[a-z0-9][a-z0-9._-]{2,29}$/';

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, self::normalize($value)) === 1;
    }

    /** Whether $value, written the way people type a username, could be one (no "@", not a phone number). */
    public static function looksLikeUsername(string $value): bool
    {
        return ! str_contains($value, '@') && preg_match('/[A-Za-z]/', $value) === 1;
    }

    /** True when no staff or investor account other than the owner's own uses the name. */
    public static function isFree(string $value, User|InvestorPortalAccount|null $except = null): bool
    {
        $name = self::normalize($value);

        $staff = User::query()->withoutGlobalScopes()->withTrashed()->where('username', $name)
            ->when($except instanceof User, fn ($query) => $query->whereKeyNot($except->getKey()));
        $investor = InvestorPortalAccount::query()->withoutGlobalScopes()->where('username', $name)
            ->when($except instanceof InvestorPortalAccount, fn ($query) => $query->whereKeyNot($except->getKey()));

        return ! $staff->exists() && ! $investor->exists();
    }
}
