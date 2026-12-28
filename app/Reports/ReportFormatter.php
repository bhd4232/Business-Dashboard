<?php

namespace App\Reports;

use App\Support\MoneyFormatter;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Turns a raw report value into what a person reads (screen, print) or what a
 * file keeps (CSV, XLSX, PDF).
 */
final class ReportFormatter
{
    /**
     * @param  bool  $onScreen  true only for the admin's report table: money, numbers and dates are in Bangla in Bangla.
     *                          Print and PDF pass false and keep Latin digits.
     */
    public static function screen(ReportColumn $column, mixed $value, bool $onScreen = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($column->type) {
            ReportColumn::MONEY => $onScreen ? MoneyFormatter::screenCurrency($value) : MoneyFormatter::currency($value),
            ReportColumn::NUMBER => $onScreen ? MoneyFormatter::screenNumber($value) : MoneyFormatter::number($value),
            ReportColumn::DATE => self::date($value, 'd M Y', $onScreen),
            ReportColumn::MONTH => self::date($value.'-01', 'M Y', $onScreen),
            // A number in a badge (stock) stays a number: headline() would drop a minus sign and turn 0 into nothing.
            ReportColumn::BADGE => match (true) {
                isset($column->labels[(string) $value]) => $column->labels[(string) $value],
                ! is_numeric($value) => (string) __((string) str((string) $value)->headline()),
                $onScreen => MoneyFormatter::screenNumber($value),
                default => MoneyFormatter::number($value),
            },
            ReportColumn::PERCENT => ($onScreen ? MoneyFormatter::screenNumber($value, 1) : MoneyFormatter::number($value, 1)).'%',
            default => (string) $value,
        };
    }

    /**
     * @param  bool  $spreadsheet  true for XLSX: numbers stay numbers so Excel can add them up
     */
    public static function file(ReportColumn $column, mixed $value, bool $spreadsheet = false): mixed
    {
        if ($value === null) {
            return '';
        }

        if (isset($column->labels[(string) $value])) {
            return $column->labels[(string) $value];
        }

        if ($column->type === ReportColumn::DATE) {
            return self::date($value, 'Y-m-d');
        }

        if ($spreadsheet && $column->isNumeric() && is_numeric($value)) {
            return $column->type === ReportColumn::NUMBER && (float) $value === floor((float) $value)
                ? (int) $value
                : (float) $value;
        }

        return $value;
    }

    private static function date(mixed $value, string $format, bool $onScreen = false): string
    {
        try {
            $date = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);
        } catch (Throwable) {
            return (string) $value;
        }

        return $onScreen ? $date->localFormat($format) : $date->format($format);
    }
}
