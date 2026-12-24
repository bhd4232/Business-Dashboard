<?php

namespace App\Reports;

use App\Support\InfoTip;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * A report's cards and grouped tables as Filament components, for the Reports page and the product page:
 * one look and one set of totals wherever a report is shown.
 */
final class ReportSections
{
    public static function stat(ReportMetric $metric): Stat
    {
        $stat = Stat::make(
            $metric->hint === null ? $metric->label : InfoTip::heading($metric->label, $metric->hint),
            $metric->formatted(true),
        )
            ->icon($metric->icon)
            ->url($metric->url);

        if (filled($line = $metric->subLine(true))) {
            $stat->description($line) // info-tip:keep (a figure under the card, not an instruction)
                ->descriptionColor($metric->tone);
        }

        return $stat;
    }

    /** A grouped table, with its total line when it has more than one row and something to add up. */
    public static function breakdown(ReportBreakdown $breakdown, ReportFilters $filters): Section
    {
        $columns = array_values(array_filter($breakdown->columns, fn (ReportColumn $column): bool => $column->onScreen));

        return Section::make($breakdown->title)
            ->infoTip($breakdown->hint)
            ->collapsible()
            ->collapsed($breakdown->collapsed)
            ->schema([
                RepeatableEntry::make('breakdown_'.$breakdown->key)
                    ->hiddenLabel()
                    ->state(self::rows($breakdown, $columns, $filters))
                    ->table(array_map(
                        fn (ReportColumn $column): TableColumn => TableColumn::make($column->label)
                            ->alignment($column->isNumeric() ? Alignment::End : Alignment::Start),
                        $columns,
                    ))
                    ->schema(array_map(fn (ReportColumn $column): TextEntry => self::entry($column, $breakdown->badges), $columns)),
            ]);
    }

    /** Green for a gain, red for a loss; nothing for zero or no figure. */
    public static function signedColor(mixed $value): ?string
    {
        return match (true) {
            ! is_numeric($value) || round((float) $value, 2) === 0.0 => null,
            (float) $value < 0 => 'danger',
            default => 'success',
        };
    }

    /**
     * @param  array<int, ReportColumn>  $columns
     * @return array<int, array<string, mixed>> the cells already written as a person reads them
     */
    private static function rows(ReportBreakdown $breakdown, array $columns, ReportFilters $filters): array
    {
        $rows = [];

        foreach ($breakdown->rows as $row) {
            $item = [];

            foreach ($columns as $column) {
                $value = $row[$column->key] ?? null;
                $item[$column->key] = ReportFormatter::screen($column, $value, true);

                if ($column->link !== null) {
                    $item['_url_'.$column->key] = ($column->link)($row, $filters);
                }

                if ($column->signed) {
                    $item['_tone_'.$column->key] = self::signedColor($value);
                }

                if ($breakdown->badges && $column->type === ReportColumn::BADGE) {
                    // The raw value picks the colour; the cell above already holds what a person reads.
                    $item['_tone_'.$column->key] = $column->colors[(string) $value] ?? $column->badgeColor;
                }
            }

            $rows[] = $item;
        }

        if (count($rows) > 1 && collect($columns)->contains(fn (ReportColumn $column): bool => $column->summed)) {
            $total = ['_total' => true];

            foreach ($columns as $index => $column) {
                $sum = collect($breakdown->rows)->sum(fn (array $row): float => (float) ($row[$column->key] ?? 0));
                $total[$column->key] = $column->summed
                    ? ReportFormatter::screen($column, $sum, true)
                    : ($index === 0 ? __('Total') : '');

                if ($column->signed && $column->summed) {
                    $total['_tone_'.$column->key] = self::signedColor($sum);
                }
            }

            $rows[] = $total;
        }

        return $rows;
    }

    private static function entry(ReportColumn $column, bool $badges): TextEntry
    {
        $item = fn (TextEntry $component, string $key): mixed => data_get($component->getContainer()->getConstantState(), $key);

        // Filament hides the label while the table has its header row, and shows it where a phone stacks the cells.
        $entry = TextEntry::make($column->key)
            ->label($column->label)
            ->placeholder('—')
            ->weight(fn (TextEntry $component): ?FontWeight => $item($component, '_total') ? FontWeight::Bold : null);

        if ($column->isNumeric()) {
            $entry->alignEnd();
        }

        if ($column->link !== null) {
            $entry->url(fn (TextEntry $component): ?string => $item($component, '_url_'.$column->key))->color('primary');
        }

        if ($column->signed) {
            $entry->color(fn (TextEntry $component): ?string => $item($component, '_tone_'.$column->key));
        }

        // The total line has no badge of its own.
        if ($badges && $column->type === ReportColumn::BADGE) {
            $entry->badge(fn (TextEntry $component): bool => ! $item($component, '_total'))
                ->color(fn (TextEntry $component): ?string => $item($component, '_tone_'.$column->key));
        }

        if ($column->copyable) {
            $entry->copyable();
        }

        return $entry;
    }
}
