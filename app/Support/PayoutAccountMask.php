<?php

namespace App\Support;

/**
 * How a payout account number is shown on the reseller portal's cards (owner-approved boards, 2026-11-06):
 * a mobile wallet number as 019XX-XXX456, a bank account as ****7721. The full number stays in the form
 * the reseller typed it in and with the store.
 */
final class PayoutAccountMask
{
    /** A saved/typed account for display: masked in the middle. */
    public static function mask(?string $method, ?string $details): string
    {
        $details = trim((string) $details);
        $digits = preg_replace('/\D+/', '', $details) ?? '';

        if ($method === 'bank') {
            return strlen($digits) >= 4 ? '****'.substr($digits, -4) : $details;
        }

        if (strlen($digits) === 11) {
            return substr($digits, 0, 3).'XX-XXX'.substr($digits, -3);
        }

        return $details;
    }

    /** A number for display in full, in the usual 01712-345678 grouping when it is a plain 11-digit mobile number. */
    public static function format(?string $details): string
    {
        $details = trim((string) $details);

        return preg_match('/^\d{11}$/', $details) ? substr($details, 0, 5).'-'.substr($details, 5) : $details;
    }
}
