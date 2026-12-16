<?php

namespace App\Support\StorefrontApi;

/**
 * A phone number as the website prints it, and in the two forms its links need. Bangladesh mobile numbers
 * (01XXXXXXXXX, 8801XXXXXXXXX, +8801XXXXXXXXX) become "+880 1XXX-XXXXXX"; any other number is only cleaned.
 */
final class PhoneDisplay
{
    /** Digits of the number with the country code: "01728714614" and "+880 1728-714614" both give "8801728714614". */
    public static function digits(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        if ($digits === '') {
            return null;
        }

        // A Bangladesh mobile number typed without the country code.
        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            return '880'.substr($digits, 1);
        }

        return $digits;
    }

    /** "+8801728714614", the form a tel: link takes. */
    public static function tel(?string $number): ?string
    {
        $digits = self::digits($number);

        return $digits === null ? null : '+'.$digits;
    }

    /** "+880 1728-714614". */
    public static function format(?string $number): ?string
    {
        $digits = self::digits($number);

        if ($digits === null) {
            return null;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '8801')) {
            return '+880 '.substr($digits, 3, 4).'-'.substr($digits, 7);
        }

        return '+'.$digits;
    }
}
