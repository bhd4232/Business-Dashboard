<?php

namespace App\Reports;

use App\Support\BanglaDigits;
use App\Support\LocalTime;

/**
 * A report is defined once: its columns and its rows. The Reports page, CSV,
 * XLSX, PDF and the printable page all read from here.
 */
abstract class ReportDefinition
{
    public const GROUP_OVERVIEW = 'Overview';

    public const GROUP_SALES = 'Sales';

    public const GROUP_PURCHASING = 'Purchasing';

    public const GROUP_INVENTORY = 'Inventory';

    public const GROUP_ACCOUNTS = 'Accounts';

    public const GROUP_SUPPLIERS = 'Suppliers';

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** One of the GROUP_* constants. */
    abstract public function group(): string;

    abstract public function icon(): string;

    /** File name without extension, e.g. "sales-report". */
    abstract public function filename(): string;

    abstract public function emptyHeading(): string;

    /**
     * @return array<ReportColumn>
     */
    abstract public function columns(ReportFilters $filters): array;

    /**
     * Raw values keyed by column key. Return a lazy collection for big tables.
     *
     * @return iterable<array<string, mixed>>
     */
    abstract public function rows(ReportFilters $filters): iterable;

    public function usesDateRange(): bool
    {
        return true;
    }

    /** One "as of" date instead of a range: the report is a running balance up to that day. */
    public function usesAsOfDate(): bool
    {
        return false;
    }

    public function usesSupplier(): bool
    {
        return false;
    }

    /** True when the report is about one product, picked in the filters. */
    public function usesProduct(): bool
    {
        return false;
    }

    /** What this one report is about, e.g. the chosen product or supplier: shown in the heading and in the files. */
    public function subject(ReportFilters $filters): ?string
    {
        return null;
    }

    /** True when the report means nothing without a supplier picked. */
    public function requiresSupplier(): bool
    {
        return false;
    }

    /** The period in words: "Last 7 days · …", or "As of …" for a balance and for a report of the figures of now. */
    public function periodLabel(ReportFilters $filters, bool $onScreen = true): ?string
    {
        if ($this->usesDateRange() && ! $this->usesAsOfDate()) {
            return DatePresets::describe($filters->from, $filters->to, $onScreen);
        }

        $day = $this->usesAsOfDate() ? $filters->to : LocalTime::now();

        return __('As of :date', ['date' => $onScreen
            ? BanglaDigits::formatDate($day, LocalTime::dateFormat())
            : $day->format(LocalTime::dateFormat())]);
    }

    /**
     * Who may open this report, on top of "reports.view" (e.g. a report full of cost prices needs
     * User::currentCanSeeCostPrice()). The page, its menu and every file check it.
     */
    public function canAccess(): bool
    {
        return true;
    }

    /**
     * The big numbers above the report.
     *
     * @return array<ReportMetric>
     */
    public function metrics(ReportFilters $filters): array
    {
        return [];
    }

    /** @return array<ReportChart> */
    public function charts(ReportFilters $filters): array
    {
        return [];
    }

    /**
     * Grouped tables under the numbers (by division, by product...).
     *
     * @return array<ReportBreakdown>
     */
    public function breakdowns(ReportFilters $filters): array
    {
        return [];
    }

    /**
     * Choices that narrow the detail list, e.g. ['returned' => __('Returned')], besides defaultViewLabel().
     * The chosen key is ReportFilters::$view; rows() and only rows() follow it.
     *
     * @return array<string, string>
     */
    public function views(): array
    {
        return [];
    }

    /** What the list shows when no view is picked. */
    public function defaultViewLabel(): string
    {
        return __('All');
    }

    /**
     * An account block shown above the table and written above it in the files.
     *
     * @return array<int, array{label: string, value: float, strong: bool, note: ?string}>
     */
    public function summary(ReportFilters $filters): array
    {
        return [];
    }

    /** Heading of the account block. */
    public function summaryTitle(): string
    {
        return __('Account');
    }

    /** A line of help shown instead of rows, e.g. "choose a supplier". */
    public function notice(ReportFilters $filters): ?string
    {
        return null;
    }

    /**
     * Default order of the on-screen table: [column key, 'asc'|'desc'].
     * Exports keep the natural (id) order.
     *
     * @return array{0: string, 1: string}|null
     */
    public function screenSort(): ?array
    {
        return null;
    }
}
