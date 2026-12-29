<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The one timezone and the one local date / time style of the whole app (owner rule 2026-12-17: Bangladesh time on
 * every action, never UTC in one place and local time in another; always the local date style, never an
 * international one). Both come from the configuration (config/app.php: APP_TIMEZONE, APP_DATE_FORMAT,
 * APP_TIME_FORMAT), never from a company or a screen. Filament's own date columns, entries and pickers use the same
 * formats (AppServiceProvider).
 */
final class LocalTime
{
    public static function zone(): string
    {
        return (string) config('app.timezone', 'Asia/Dhaka');
    }

    /** "17 Dec 2026" by default. */
    public static function dateFormat(): string
    {
        return (string) config('app.date_format', 'd M Y');
    }

    /** "08:30 PM" by default. */
    public static function timeFormat(): string
    {
        return (string) config('app.time_format', 'h:i A');
    }

    /** "17 Dec 2026, 08:30 PM" by default. */
    public static function dateTimeFormat(): string
    {
        return self::dateFormat().', '.self::timeFormat();
    }

    /** Now, in the app's timezone. */
    public static function now(): Carbon
    {
        return Carbon::now(self::zone());
    }

    /** Today's date (Y-m-d) in the app's timezone, for date columns such as an order or payment date. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** A date shown on a screen, in the admin's language (Bangla month names and digits in Bangla). */
    public static function date(?CarbonInterface $value, string $empty = ''): string
    {
        return $value === null ? $empty : BanglaDigits::formatDate($value->copy()->setTimezone(self::zone()), self::dateFormat());
    }

    /** A date and time shown on a screen, always in the app's timezone. */
    public static function dateTime(?CarbonInterface $value, string $empty = ''): string
    {
        return $value === null ? $empty : BanglaDigits::formatDate($value->copy()->setTimezone(self::zone()), self::dateTimeFormat());
    }

    /** A time of day shown on a screen, always in the app's timezone. */
    public static function time(?CarbonInterface $value, string $empty = ''): string
    {
        return $value === null ? $empty : BanglaDigits::formatDate($value->copy()->setTimezone(self::zone()), self::timeFormat());
    }

    /** The time alone for a moment today, date and time otherwise: for lists of recent and coming things. */
    public static function todayOrDateTime(?CarbonInterface $value, string $empty = ''): string
    {
        if ($value === null) {
            return $empty;
        }

        return $value->copy()->setTimezone(self::zone())->isSameDay(self::now()) ? self::time($value) : self::dateTime($value);
    }

    /**
     * A format for Filament's own date display, in the admin's language: Bangla writes the day without a leading zero
     * and the full month name (as BanglaDigits::formatDate() does), English keeps the configured format.
     */
    public static function filamentFormat(string $format): string
    {
        if (app()->getLocale() !== 'bn') {
            return $format;
        }

        return (string) preg_replace('/^d(?= )/', 'j', str_replace('M', 'F', $format));
    }
}
