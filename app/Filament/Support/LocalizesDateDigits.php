<?php

namespace App\Filament\Support;

use App\Support\BanglaDigits;
use App\Support\LocalTime;
use Carbon\Carbon;
use Closure;

/**
 * A text column or entry that shows a date, a time or "3 days ago" prints its digits in Bangla when the admin is
 * in Bangla (owner request 2026-11-16). Other text columns (order numbers, SKUs, phone numbers, IDs) never go
 * through here, so identifiers stay in Latin digits.
 */
trait LocalizesDateDigits
{
    protected bool $localizesDateDigits = false;

    public function date(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::date($format, $timezone);
    }

    public function dateTime(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::dateTime($format, $timezone);
    }

    public function time(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::time($format, $timezone);
    }

    public function isoDate(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::isoDate($format, $timezone);
    }

    public function isoDateTime(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::isoDateTime($format, $timezone);
    }

    public function isoTime(string|Closure|null $format = null, string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::isoTime($format, $timezone);
    }

    public function since(string|Closure|null $timezone = null): static
    {
        $this->localizesDateDigits = true;

        return parent::since($timezone);
    }

    public function formatState(mixed $state): mixed
    {
        $text = parent::formatState($state);

        if (! $this->localizesDateDigits || ! is_string($text)) {
            return $text;
        }

        // Filament prints the time first even in Bangla: name the part of the day, and put it where the rest of the app does.
        if (app()->getLocale() === 'bn' && preg_match('/[0-9]:[0-9]{2}/', $text) === 1 && filled($state)) {
            $text = BanglaDigits::dayPart($text, Carbon::parse($state)->setTimezone(LocalTime::zone()));
        }

        return BanglaDigits::localize($text);
    }
}
