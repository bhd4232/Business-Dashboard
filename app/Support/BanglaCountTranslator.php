<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/**
 * Filament's own sentences carry counts ("3 of 10 results", "2 records selected"). In Bangla those counts are
 * printed in Bangla digits (owner request 2026-11-16). Only Filament's translation keys (`filament…::`) are
 * touched, and never a value named like an identifier (`key`, `id`), so IDs stay in Latin digits. The app's
 * own `__()` strings are never changed here.
 */
class BanglaCountTranslator extends Translator
{
    private const IDENTIFIER_PLACEHOLDERS = ['key', 'id', 'record', 'reference', 'number'];

    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        return parent::get($key, $this->localizeCounts((string) $key, $replace, $locale), $locale, $fallback);
    }

    public function choice($key, $number, array $replace = [], $locale = null)
    {
        if (is_countable($number)) {
            $number = count($number);
        }

        if (! isset($replace['count'])) {
            $replace['count'] = $number;
        }

        return parent::choice($key, $number, $this->localizeCounts((string) $key, $replace, $locale), $locale);
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    private function localizeCounts(string $key, array $replace, ?string $locale): array
    {
        if (($locale ?? $this->locale()) !== 'bn' || ! str_starts_with($key, 'filament')) {
            return $replace;
        }

        foreach ($replace as $name => $value) {
            if (in_array((string) $name, self::IDENTIFIER_PLACEHOLDERS, true)) {
                continue;
            }

            if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value))) {
                $replace[$name] = strtr((string) $value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
            }
        }

        return $replace;
    }
}
