<?php

namespace App\Reports;

/**
 * A chart of a report: a line (change over time), a bar (compare) or a doughnut (parts of one whole).
 * The colours are the validated categorical order of the dataviz method (blue, orange, aqua, yellow,
 * magenta, green, violet, red), so a series keeps its colour across filters.
 */
final class ReportChart
{
    public const PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

    public const COLOR_BLUE = '#257de0';

    public const COLOR_ORANGE = '#f47230';

    public const COLOR_AQUA = '#00b894';

    public const COLOR_YELLOW = '#f2a600';

    public const COLOR_MAGENTA = '#ee7fac';

    public const COLOR_GREEN = '#008a17';

    public const COLOR_VIOLET = '#6a4ce2';

    public const COLOR_RED = '#ec4647';

    /** @var array<int, string> */
    public array $labels = [];

    /** @var array<int, array{label: string, data: array<int, float|int>, color: string|array<int, string>}> */
    public array $series = [];

    public ?string $hint = null;

    public bool $wide = false;

    /** A bar chart that runs left to right, for long names. */
    public bool $horizontal = false;

    /** Change over time: no grouped table holds these figures, so the files draw this chart as one. */
    public bool $overTime = false;

    private function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $title,
    ) {}

    public static function line(string $key, string $title): self
    {
        return new self($key, 'line', $title);
    }

    public static function bar(string $key, string $title): self
    {
        return new self($key, 'bar', $title);
    }

    public static function doughnut(string $key, string $title): self
    {
        return new self($key, 'doughnut', $title);
    }

    /** @param  array<int, string>  $labels */
    public function labels(array $labels): self
    {
        $this->labels = array_values($labels);

        return $this;
    }

    /**
     * @param  array<int, float|int>  $data
     * @param  string|array<int, string>|null  $color  one colour, or one for each bar or slice
     */
    public function series(string $label, array $data, string|array|null $color = null): self
    {
        $this->series[] = [
            'label' => $label,
            'data' => array_map(fn (float|int $value): float => round((float) $value, 2), array_values($data)),
            'color' => $color ?? self::PALETTE[count($this->series) % count(self::PALETTE)],
        ];

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function wide(): self
    {
        $this->wide = true;

        return $this;
    }

    public function overTime(): self
    {
        $this->overTime = true;

        return $this;
    }

    public function horizontal(): self
    {
        $this->horizontal = true;

        return $this;
    }

    /** True when there is nothing worth drawing: no figures, or a single point, which compares with nothing. */
    public function isEmpty(): bool
    {
        return count($this->labels) < 2 || collect($this->series)->every(
            fn (array $series): bool => collect($series['data'])->every(fn (float $value): bool => $value == 0.0),
        );
    }

    /** @return array<string, mixed> what a Livewire chart component keeps */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'title' => $this->title,
            'labels' => $this->labels,
            'series' => $this->series,
            'hint' => $this->hint,
            'horizontal' => $this->horizontal,
        ];
    }
}
