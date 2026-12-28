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
            $text = self::dayPart($text, $date);
        }

        return self::localize($text);
    }

    /** "AM" / "PM" in an already formatted time becomes the Bangla part of the day ("সকাল", "বিকাল"), by the hour of $at. */
    public static function dayPart(string $text, \Carbon\CarbonInterface $at): string
    {
        return (string) preg_replace('/\b(AM|PM)\b/', $at->copy()->locale('bn')->isoFormat('a'), $text);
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
