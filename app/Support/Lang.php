<?php

namespace App\Support;

/**
 * Small translation helpers for the admin screens (owner request 2026-11-16, Bangla admin).
 */
class Lang
{
    /**
     * A constant label map ("confirmed" => "Confirmed") with every label translated, keys untouched.
     * A label with no key in lang/bn.json stays English.
     *
     * @param  array<string, string>  $labels
     * @return array<string, string>
     */
    public static function map(array $labels): array
    {
        return array_map(fn (string $label): string => __($label), $labels);
    }
}
