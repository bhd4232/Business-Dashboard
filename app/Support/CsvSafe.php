<?php

namespace App\Support;

/**
 * A CSV export is opened in Excel, which runs a cell that starts with = + - @ as a formula.
 * Names, addresses and notes are typed by people outside the company (checkout, chat), so
 * such a cell gets a leading apostrophe and is shown as text. Plain numbers and phone
 * numbers (-120.50, +8801711111111) are left as they are.
 */
final class CsvSafe
{
    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(self::cell(...), $row);
    }

    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || ! in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return $value;
        }

        return preg_match('/^[+-]?[\d.,\s]+%?$/', $value) === 1 ? $value : "'".$value;
    }
}
