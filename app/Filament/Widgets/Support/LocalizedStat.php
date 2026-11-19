<?php

namespace App\Filament\Widgets\Support;

use App\Support\BanglaDigits;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * A stat card whose value is a number or an amount reads in Bangla digits in Bangla (owner request 2026-11-18). The
 * card is given the real number; only the text printed is converted. Text with letters in it is left as it is.
 */
class LocalizedStat extends Stat
{
    public function getValue(): mixed
    {
        $value = parent::getValue();

        if (app()->getLocale() !== 'bn') {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return BanglaDigits::localize((string) $value);
        }

        return is_string($value) && preg_match('/^[\s৳$€£¥0-9,.\-+%—]+$/u', $value) === 1
            ? BanglaDigits::localize(BanglaDigits::lakhGroups($value))
            : $value;
    }
}
