<?php

namespace App\Reports;

use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;

/**
 * One big number at the top of a report (Sales, Cost, Net profit...). The screen, print, PDF and Excel
 * summary all read the same list, so they can never show different figures.
 */
final class ReportMetric
{
    public const MONEY = 'money';

    public const NUMBER = 'number';

    public const PERCENT = 'percent';

    /** A Filament colour: primary, success, danger, warning, info or gray. */
    public string $tone = 'gray';

    public string $icon = 'heroicon-o-chart-bar';

    /** How the number is worked out, shown in an ⓘ. */
    public ?string $hint = null;

    /** @var array{0: string, 1: array<string, mixed>}|null translation key and its numbers */
    private ?array $sub = null;

    /** Where a click on the card goes (a filtered list), on screen only. */
    public ?string $url = null;

    /** The one number the report is about: it takes two places on the screen. */
    public bool $lead = false;

    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly float|int|null $value,
        public readonly string $type,
    ) {}

    public static function money(string $key, string $label, float|int|null $value): self
    {
        return new self($key, $label, $value === null ? null : round((float) $value, 2), self::MONEY);
    }

    public static function number(string $key, string $label, float|int|null $value): self
    {
        return new self($key, $label, $value, self::NUMBER);
    }

    public static function percent(string $key, string $label, ?float $value): self
    {
        return new self($key, $label, $value === null ? null : round($value, 1), self::PERCENT);
    }

    public function tone(string $tone): self
    {
        $this->tone = $tone;

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * A small line under the number, e.g. sub(':count orders', ['count' => 12]) or
     * sub(':amount still due', ['amount' => ['money', 500]]). The text is translated here.
     *
     * @param  array<string, mixed>  $values
     */
    public function sub(string $text, array $values = []): self
    {
        $this->sub = [$text, $values];

        return $this;
    }

    /** The same figure without its small line, where the page around it already says that. */
    public function withoutSub(): self
    {
        $metric = clone $this;
        $metric->sub = null;

        return $metric;
    }

    public function url(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function lead(): self
    {
        $this->lead = true;

        return $this;
    }

    /** The value as a person reads it: Bangla digits on screen in Bangla, Latin digits in files. */
    public function formatted(bool $onScreen = false): string
    {
        if ($this->value === null) {
            return '—';
        }

        return match ($this->type) {
            self::MONEY => $onScreen ? MoneyFormatter::screenCurrency($this->value) : MoneyFormatter::currency($this->value),
            self::PERCENT => ($onScreen ? MoneyFormatter::screenNumber($this->value, 1) : MoneyFormatter::number($this->value, 1)).'%',
            default => $onScreen ? MoneyFormatter::screenNumber($this->value) : MoneyFormatter::number($this->value),
        };
    }

    public function subLine(bool $onScreen = false): ?string
    {
        if ($this->sub === null) {
            return null;
        }

        [$text, $values] = $this->sub;

        $replace = [];

        foreach ($values as $name => $value) {
            if (is_array($value) && ($value[0] ?? null) === 'money') {
                $replace[$name] = $onScreen ? MoneyFormatter::screenCurrency($value[1]) : MoneyFormatter::currency($value[1]);
            } elseif (is_int($value) || is_float($value)) {
                $replace[$name] = $onScreen ? BanglaDigits::localize(MoneyFormatter::number($value)) : MoneyFormatter::number($value);
            } else {
                $replace[$name] = (string) $value;
            }
        }

        return __($text, $replace);
    }
}
