<?php

namespace App\Reports;

use App\Support\BanglaDigits;
use App\Support\LocalTime;
use Carbon\CarbonInterface;

/** The quick date choices above every report, and the words for a chosen period. */
final class DatePresets
{
    /**
     * @return array<string, array{label: string, from: string, to: string}>
     */
    public static function all(): array
    {
        $today = LocalTime::now()->startOfDay();
        $lastMonth = $today->copy()->subMonthNoOverflow();

        $preset = fn (string $label, CarbonInterface $from, CarbonInterface $to): array => [
            'label' => $label,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];

        return [
            'today' => $preset(__('Today'), $today, $today),
            'yesterday' => $preset(__('Yesterday'), $today->copy()->subDay(), $today->copy()->subDay()),
            'last-3-days' => $preset(__('Last 3 days'), $today->copy()->subDays(2), $today),
            'last-7-days' => $preset(__('Last 7 days'), $today->copy()->subDays(6), $today),
            'last-30-days' => $preset(__('Last 30 days'), $today->copy()->subDays(29), $today),
            'this-month' => $preset(__('This month'), $today->copy()->startOfMonth(), $today),
            'last-month' => $preset(__('Last month'), $lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth()),
            'this-year' => $preset(__('This year'), $today->copy()->startOfYear(), $today),
        ];
    }

    /** The preset whose two dates are exactly these, or null for a range of the person's own. */
    public static function keyFor(CarbonInterface $from, CarbonInterface $to): ?string
    {
        foreach (self::all() as $key => $preset) {
            if ($preset['from'] === $from->toDateString() && $preset['to'] === $to->toDateString()) {
                return $key;
            }
        }

        return null;
    }

    /**
     * "Today · 24 Dec 2026" or "01 Dec 2026 – 24 Dec 2026". On screen the date follows the admin's
     * language; files keep Latin digits like their money.
     */
    public static function describe(CarbonInterface $from, CarbonInterface $to, bool $onScreen = true): string
    {
        $key = self::keyFor($from, $to);
        $label = $key === null ? null : self::all()[$key]['label'];
        $dates = self::dates($from, $to, $onScreen);

        return $label === null ? $dates : "{$label} · {$dates}";
    }

    /** The two dates alone, "01 Dec 2026 – 24 Dec 2026", or the one day. */
    public static function dates(CarbonInterface $from, CarbonInterface $to, bool $onScreen = true): string
    {
        $date = fn (CarbonInterface $value): string => $onScreen
            ? BanglaDigits::formatDate($value, LocalTime::dateFormat())
            : $value->format(LocalTime::dateFormat());

        return $from->isSameDay($to) ? $date($from) : $date($from).' – '.$date($to);
    }
}
