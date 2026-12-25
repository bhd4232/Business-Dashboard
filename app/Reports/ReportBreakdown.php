<?php

namespace App\Reports;

/**
 * A grouped table of a report ("Sales by division", "Top products"). Columns are ReportColumn, so the
 * screen, print, PDF and Excel format them the same way.
 */
final class ReportBreakdown
{
    /** @var array<ReportColumn> */
    public array $columns = [];

    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public ?string $hint = null;

    /** Column key drawn as a bar that compares the rows with each other. */
    public ?string $bar = null;

    /** Takes the full width instead of half. */
    public bool $wide = false;

    /** Shown closed; the person opens it when wanted. */
    public bool $collapsed = false;

    private function __construct(
        public readonly string $key,
        public readonly string $title,
    ) {}

    public static function make(string $key, string $title): self
    {
        return new self($key, $title);
    }

    /** @param  array<ReportColumn>  $columns */
    public function columns(array $columns): self
    {
        $this->columns = $columns;

        return $this;
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    public function rows(iterable $rows): self
    {
        $this->rows = [];

        foreach ($rows as $row) {
            $this->rows[] = $row;
        }

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function bar(string $column): self
    {
        $this->bar = $column;

        return $this;
    }

    public function wide(): self
    {
        $this->wide = true;

        return $this;
    }

    public function collapsed(): self
    {
        $this->collapsed = true;

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /** The largest value of the bar column, to size the bars. */
    public function barMax(): float
    {
        if ($this->bar === null) {
            return 0.0;
        }

        return (float) collect($this->rows)->max(fn (array $row): float => abs((float) ($row[$this->bar] ?? 0)));
    }
}
