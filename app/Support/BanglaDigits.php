<?php

namespace App\Support;

/**
 * Bangla digits for dates, times and counts (owner request 2026-11-16).
 *
 * Only for text the screen builds for people to read, such as "16 November 2026" or "3 of 10". Identifiers
 * (order and invoice numbers, SKUs, tracking IDs, phone numbers, record IDs) are the keys people search by, so
 * they are never passed through here and stay in Latin digits.
 */
class BanglaDigits
{
    private const MAP = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** Latin digits become Bangla digits when the admin is in Bangla; any other language is returned as it is. */
    public static function localize(string $text): string
    {
        return app()->getLocale() === 'bn' ? strtr($text, self::MAP) : $text;
    }

    /**
     * A date or time the screens print by hand, in the admin's language. English keeps the format as it is. Bangla
     * writes the day first with the full month name ("16 November 2026") and names the part of the day
     * ("সকাল") instead of AM/PM; digits become Bangla digits.
     */
    public static function formatDate(\Carbon\CarbonInterface $date, string $format): string
    {
        if (app()->getLocale() !== 'bn') {
            return $date->translatedFormat($format);
        }

        $format = (string) preg_replace('/^M (j|d), Y/', '$1 F Y', $format);
        $format = (string) preg_replace('/^d(?= )/', 'j', str_replace('M', 'F', $format));
        $text = $date->translatedFormat($format);

        if (str_contains($format, 'A')) {
            $text = (string) preg_replace('/\b(AM|PM)\b/', $date->copy()->locale('bn')->isoFormat('a'), $text);
        }

        return self::localize($text);
    }

    /** The same for a number that is only a count (not an identifier). */
    public static function number(int|float|string $value): string
    {
        return self::localize((string) $value);
    }
}
