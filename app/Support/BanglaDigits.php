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

    /** Bangla digits as Latin ones, for what a person types into a search box. */
    public static function toLatin(string $text): string
    {
        return strtr($text, array_flip(self::MAP));
    }

    /**
     * A date or time the screens print by hand, in the admin's language. English keeps the format as it is. Bangla
     * writes the day first with the full month name ("16 November 2026") and names the part of the day before the
     * time ("সকাল 09:14") instead of AM/PM after it; digits become Bangla digits.
     */
    public static function formatDate(\Carbon\CarbonInterface $date, string $format): string
    {
        if (app()->getLocale() !== 'bn') {
            return $date->translatedFormat($format);
        }

        $format = (string) preg_replace('/^M (j|d), Y/', '$1 F Y', $format);
        $format = (string) preg_replace('/^d(?= )/', 'j', str_replace('M', 'F', $format));
        $text = $date->translatedFormat($format);

        if (preg_match('/(?<!\\\\)[Aa]/', $format) === 1) {
            $text = self::dayPart($text, $date);
        }

        return self::localize($text);
    }

    /**
     * "10:06 PM" in an already formatted time becomes "রাত 10:06": Bangla names the part of the day first. The word
     * is chosen by the hour of $at; Carbon's own Bangla words (it calls 10 in the morning "দুপুর") are replaced too.
     * Text in any other language is returned as it is.
     */
    public static function dayPart(string $text, \Carbon\CarbonInterface $at): string
    {
        if (app()->getLocale() !== 'bn') {
            return $text;
        }

        $part = self::partOfDay((int) $at->format('G'));
        $words = 'AM|PM|am|pm|ভোর|সকাল|দুপুর|বিকাল|সন্ধ্যা|রাত';
        $text = (string) preg_replace('/([0-9০-৯]{1,2}:[0-9০-৯]{2}(?::[0-9০-৯]{2})?)\s*(?:'.$words.')/u', $part.' $1', $text);

        // AM / PM standing on its own.
        return (string) preg_replace('/\b(AM|PM)\b/', $part, $text);
    }

    /** The word Bangladesh uses for an hour of the day (0 to 23). */
    private static function partOfDay(int $hour): string
    {
        return match (true) {
            $hour < 4 => 'রাত',
            $hour < 6 => 'ভোর',
            $hour < 12 => 'সকাল',
            $hour < 15 => 'দুপুর',
            $hour < 18 => 'বিকাল',
            $hour < 20 => 'সন্ধ্যা',
            default => 'রাত',
        };
    }

    /**
     * PHP's number_format() for a number a person reads on screen: the same grouping, then Bangla digits in Bangla.
     * The arithmetic is always done on the real number; only the text shown is converted (owner request 2026-11-18).
     * Anything a program reads (an input's value, a CSV cell, an API field) keeps using number_format() as before.
     */
    public static function numberFormat(float|int|string|null $number, int $decimals = 0, ?string $decimalSeparator = '.', ?string $thousandsSeparator = ','): string
    {
        $text = number_format((float) $number, $decimals, $decimalSeparator, $thousandsSeparator);

        return self::localize($thousandsSeparator === ',' ? self::lakhGroups($text) : $text);
    }

    /**
     * In Bangla, thousands are grouped the Bangladeshi way (12,34,567), which is also how Filament's own number
     * columns print in Bangla; English keeps 1,234,567. "1,234,567.50" -> "12,34,567.50"; text without a grouped
     * whole part is returned as it is.
     */
    public static function lakhGroups(string $formatted): string
    {
        if (app()->getLocale() !== 'bn') {
            return $formatted;
        }

        return (string) preg_replace_callback('/(?<![\d,.])(\d{1,3}(?:,\d{3})+)(?!\d)/', static function (array $m): string {
            $digits = str_replace(',', '', $m[1]);
            $head = substr($digits, 0, -3);

            return implode(',', array_reverse(array_map('strrev', str_split(strrev($head), 2)))).','.substr($digits, -3);
        }, $formatted);
    }

    /** The same for a number that is only a count (not an identifier). */
    public static function number(int|float|string $value): string
    {
        return self::localize((string) $value);
    }
}
