<?php

namespace App\Reports;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The filters every report understands. Dates are parsed defensively: a bad
 * or reversed date range never throws, it falls back to today / is swapped.
 */
final class ReportFilters
{
    /** A date outside this window is a typing mistake: a report of it would be thousands of empty days. */
    private const EARLIEST = '2000-01-01';

    private const YEARS_AHEAD = 1;

    public function __construct(
        public readonly CarbonInterface $from,
        public readonly CarbonInterface $to,
        public readonly ?int $supplierId = null,
        public readonly ?int $productId = null,
        public readonly ?string $view = null,
    ) {}

    public static function make(mixed $from = null, mixed $to = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): self
    {
        $start = self::clamp(self::parse($from));
        $end = self::clamp(self::parse($to));

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        return new self($start->startOfDay(), $end->endOfDay(), $supplierId ?: null, $productId ?: null, $view ?: null);
    }

    /** Filters for one report: an "as of" report has a single date, so the start follows it. */
    public static function forReport(ReportDefinition $report, mixed $from = null, mixed $to = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): self
    {
        return self::make(
            $report->usesAsOfDate() ? $to : $from,
            $to,
            $supplierId,
            $productId,
            $view !== null && array_key_exists($view, $report->views()) ? $view : null,
        );
    }

    public function key(): string
    {
        return implode('|', [
            $this->from->toDateString(),
            $this->to->toDateString(),
            $this->supplierId,
            $this->productId,
            $this->view,
        ]);
    }

    private static function clamp(Carbon $date): Carbon
    {
        $earliest = Carbon::parse(self::EARLIEST);
        $latest = now()->addYears(self::YEARS_AHEAD);

        return $date->lt($earliest) ? $earliest : ($date->gt($latest) ? $latest : $date);
    }

    private static function parse(mixed $value): Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return now();
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return now();
        }
    }
}
