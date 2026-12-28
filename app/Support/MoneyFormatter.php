<?php

namespace App\Support;

class MoneyFormatter
{
    public static function symbol(string $currency = 'BDT'): string
    {
        return match (strtoupper(trim($currency))) {
            'BDT' => '৳',
            'USD', 'CAD', 'AUD', 'NZD', 'SGD', 'HKD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'AED' => 'د.إ',
            'INR' => '₹',
            'JPY', 'CNY' => '¥',
            'KRW' => '₩',
            'THB' => '฿',
            'MYR' => 'RM',
            'PKR' => '₨',
            default => '¤',
        };
    }

    public static function label(string $currency = 'BDT'): string
    {
        $currency = strtoupper(trim($currency)) ?: 'BDT';

        return "{$currency} (".self::symbol($currency).')';
    }

    public static function number(float|int|string|null $amount, int $maxDecimals = 2): string
    {
        if (! is_numeric($amount)) {
            return '0';
        }

        $formatted = number_format((float) $amount, $maxDecimals, '.', ',');

        // Only the zeros after a decimal point are spare; "500" with no decimals must stay 500.
        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * The amount as text for a screen (owner request 2026-11-18): Bangla digits when the admin is in Bangla, the
     * same as number() otherwise. The figure itself is never changed, so calculations, exports and anything sent
     * to another system keep using number() / currency(), which always give Latin digits.
     */
    public static function screenNumber(float|int|string|null $amount, int $maxDecimals = 2): string
    {
        return BanglaDigits::localize(BanglaDigits::lakhGroups(self::number($amount, $maxDecimals)));
    }

    public static function screenCurrency(float|int|string|null $amount, string $currency = 'BDT', int $maxDecimals = 2): string
    {
        return self::symbol($currency).' '.self::screenNumber($amount, $maxDecimals);
    }

    public static function currency(float|int|string|null $amount, string $currency = 'BDT', int $maxDecimals = 2): string
    {
        return self::symbol($currency).' '.self::number($amount, $maxDecimals);
    }
}
