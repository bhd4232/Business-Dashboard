<?php

namespace App\Reports\Figures;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * The time axis of a report's "over time" chart: one point per day, or per month when the period is long (the
 * same rule as the Sales report's trend). Every day or month of the period appears, also those with nothing.
 */
final class PeriodBuckets
{
    public readonly string $step;

    /** @var array<string, string> bucket key => label */
    private array $labels = [];

    public function __construct(CarbonInterface $from, CarbonInterface $to)
    {
        $this->step = $from->diffInDays($to) > 62 ? 'month' : 'day';

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $this->labels[$this->keyOf($day->toDateString())] ??= Carbon::parse($day->toDateString())->format($this->step === 'month' ? 'M Y' : 'd M');
        }
    }

    /** @return array<int, string> */
    public function labels(): array
    {
        return array_values($this->labels);
    }

    /**
     * What the rows add up to in each day or month, in the order of labels().
     *
     * @param  iterable<object>  $rows  each with a date and an amount
     * @return array<int, float>
     */
    public function sum(iterable $rows, string $date = 'date', string $amount = 'amount'): array
    {
        $sums = array_fill_keys(array_keys($this->labels), 0.0);

        foreach ($rows as $row) {
            $key = $this->keyOf(substr((string) $row->{$date}, 0, 10));

            if (isset($sums[$key])) {
                $sums[$key] += (float) $row->{$amount};
            }
        }

        return array_values(array_map(fn (float $sum): float => round($sum, 2), $sums));
    }

    private function keyOf(string $date): string
    {
        return $this->step === 'month' ? substr($date, 0, 7) : $date;
    }
}
