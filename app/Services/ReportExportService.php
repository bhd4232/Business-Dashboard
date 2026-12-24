<?php

namespace App\Services;

use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportFormatter;
use App\Reports\ReportMetric;
use App\Reports\ReportRegistry;
use App\Support\CsvSafe;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds the file and print versions of a report from its ReportDefinition.
 */
class ReportExportService
{
    /** A PDF of thousands of lines is slow and unreadable: the list is cut here, Excel keeps every row. */
    public const PDF_ROW_LIMIT = 500;

    public function __construct(
        protected AuditLogService $auditLogs,
    ) {}

    /** The report behind a type, or 404; 403 when this person may not open it. */
    public function definition(string $type): ReportDefinition
    {
        $definition = ReportRegistry::find($type);

        abort_if($definition === null, 404);
        abort_unless($definition->canAccess(), 403);

        return $definition;
    }

    /**
     * Everything a file or print view needs.
     *
     * @return array{
     *     filename: string, title: string, headings: array<string>, rows: iterable<array<mixed>>,
     *     date_from: CarbonInterface, date_to: CarbonInterface, uses_dates: bool, as_of: bool,
     *     summary: array<int, array{label: string, value: float, strong: bool, note: ?string}>, summary_title: string,
     *     columns: Collection<int, ReportColumn>, definition: ReportDefinition, filters: ReportFilters
     * }
     */
    public function export(string $type, ?string $dateFrom = null, ?string $dateTo = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): array
    {
        [$definition, $filters, $columns] = $this->prepare($type, $dateFrom, $dateTo, $supplierId, $productId, $view, forExport: true);

        return [
            'filename' => $definition->filename().'.csv',
            'title' => $definition->title(),
            'headings' => $columns->map(fn (ReportColumn $column): string => $column->label)->all(),
            'rows' => $this->fileRows($definition->rows($filters), $columns, false),
            'date_from' => $filters->from,
            'date_to' => $filters->to,
            'uses_dates' => $definition->usesDateRange(),
            'as_of' => $definition->usesAsOfDate(),
            'summary' => $definition->summary($filters),
            'summary_title' => $definition->summaryTitle(),
            'columns' => $columns,
            'definition' => $definition,
            'filters' => $filters,
        ];
    }

    public function download(string $type, ?string $dateFrom = null, ?string $dateTo = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): StreamedResponse
    {
        $export = $this->export($type, $dateFrom, $dateTo, $supplierId, $productId, $view);

        return response()->streamDownload(function () use ($export): void {
            $handle = fopen('php://output', 'w');
            // Byte-order mark: Excel then reads the file as UTF-8, so Bangla names stay readable.
            fwrite($handle, "\xEF\xBB\xBF");

            if ($export['summary'] !== []) {
                fputcsv($handle, [$export['summary_title']]);

                foreach ($export['summary'] as $line) {
                    fputcsv($handle, CsvSafe::row([$line['label'], $line['value'], $line['note'] ?? '']));
                }

                fputcsv($handle, []);
            }

            fputcsv($handle, $export['headings']);

            foreach ($export['rows'] as $row) {
                fputcsv($handle, CsvSafe::row($row));
            }

            fclose($handle);
        }, $export['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Sheet 1: the figures, the account and the full list (the list is what people filter in Excel).
     * Sheet 2: the grouped tables.
     */
    public function downloadXlsx(string $type, ?string $dateFrom = null, ?string $dateTo = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): StreamedResponse
    {
        [$definition, $filters, $columns] = $this->prepare($type, $dateFrom, $dateTo, $supplierId, $productId, $view, forExport: true);
        $overview = $this->overview($definition, $filters);
        $rows = $this->fileRows($definition->rows($filters), $columns, true);
        $filename = $definition->filename().'.xlsx';

        return response()->streamDownload(function () use ($columns, $rows, $definition, $overview): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName($this->sheetName($definition->title()));
            $bold = (new Style)->setFontBold();

            if ($overview['period'] !== null || $overview['subject'] !== null) {
                $writer->addRow(Row::fromValues([implode(' — ', array_filter([$definition->title(), $overview['subject']])), $overview['period'], $overview['view'] ?? ''], $bold));
                $writer->addRow(Row::fromValues([]));
            }

            foreach ($overview['metrics'] as $metric) {
                $writer->addRow(Row::fromValues([$metric->label, $metric->value ?? '', $metric->subLine() ?? '']));
            }

            if ($overview['metrics'] !== []) {
                $writer->addRow(Row::fromValues([]));
            }

            if ($overview['summary'] !== []) {
                $writer->addRow(Row::fromValues([$overview['summary_title']], $bold));

                foreach ($overview['summary'] as $line) {
                    $writer->addRow(Row::fromValues([$line['label'], $line['value'], $line['note'] ?? ''], $line['strong'] ? $bold : null));
                }

                $writer->addRow(Row::fromValues([]));
            }

            $writer->addRow(Row::fromValues(
                $columns->map(fn (ReportColumn $column): string => $column->label)->all(),
                $bold,
            ));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }

            if ($overview['breakdowns'] !== []) {
                $writer->addNewSheetAndMakeItCurrent()->setName($this->sheetName(__('Breakdowns')));

                foreach ($overview['breakdowns'] as $breakdown) {
                    $shown = array_values(array_filter($breakdown->columns, fn (ReportColumn $column): bool => $column->inExport));
                    $writer->addRow(Row::fromValues([$breakdown->title], $bold));
                    $writer->addRow(Row::fromValues(array_map(fn (ReportColumn $column): string => $column->label, $shown), $bold));

                    foreach ($this->fileRows($breakdown->rows, collect($shown), true) as $row) {
                        $writer->addRow(Row::fromValues($row));
                    }

                    $writer->addRow(Row::fromValues([]));
                }
            }

            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Rows as a person reads them (formatted money and dates), plus the
     * summed columns, for the printable page.
     *
     * @return array{columns: Collection<int, ReportColumn>, rows: array<int, array<string, string>>, totals: array<string, string>, summary: array<int, array{label: string, value: string, strong: bool, note: ?string}>, summary_title: string, subject: ?string, period: ?string, view: ?string, metrics: array<int, ReportMetric>, breakdowns: array<int, ReportBreakdown>, charts: array<int, ReportChart>}
     */
    public function printable(string $type, ?string $dateFrom = null, ?string $dateTo = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): array
    {
        [$definition, $filters, $columns] = $this->prepare($type, $dateFrom, $dateTo, $supplierId, $productId, $view, forExport: false);

        $rows = collect($definition->rows($filters))->values();

        if ($sort = $definition->screenSort()) {
            $rows = $sort[1] === 'desc' ? $rows->sortByDesc($sort[0]) : $rows->sortBy($sort[0]);
        }

        $overview = $this->overview($definition, $filters);

        return [
            ...$overview,
            'columns' => $columns,
            'rows' => $rows
                ->map(fn (array $row): array => $columns
                    ->mapWithKeys(fn (ReportColumn $column): array => [
                        $column->key => ReportFormatter::screen($column, $row[$column->key] ?? null),
                    ])
                    ->all())
                ->values()
                ->all(),
            'totals' => $this->totals($columns, $rows),
            'summary' => collect($overview['summary'])
                ->map(fn (array $line): array => [...$line, 'value' => ReportFormatter::screen(ReportColumn::money('value', $line['label']), $line['value'])])
                ->all(),
        ];
    }

    /**
     * The management PDF: the figures, the account, the grouped tables and the list (capped).
     *
     * @return array<string, mixed>
     */
    public function pdfData(string $type, ?string $dateFrom = null, ?string $dateTo = null, ?int $supplierId = null, ?int $productId = null, ?string $view = null): array
    {
        $data = $this->printable($type, $dateFrom, $dateTo, $supplierId, $productId, $view);
        $count = count($data['rows']);

        return [
            ...$data,
            'title' => implode(' — ', array_filter([$this->definition($type)->title(), $data['subject']])),
            'filename' => $this->definition($type)->filename().'.pdf',
            'row_count' => $count,
            'rows' => array_slice($data['rows'], 0, self::PDF_ROW_LIMIT),
            'truncated' => $count > self::PDF_ROW_LIMIT,
            // mPDF ignores the width of an empty box, but stretches a picture: a one-pixel picture of a colour is a bar.
            'barImage' => $this->swatch(ReportChart::COLOR_BLUE),
        ];
    }

    /** A 1×1 PNG of one colour as a data URI. */
    private function swatch(string $hex): string
    {
        $image = imagecreatetruecolor(1, 1);
        imagefill($image, 0, 0, imagecolorallocate($image, ...sscanf($hex, '#%02x%02x%02x')));

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * What surrounds the list on screen, in the files too.
     *
     * @return array{subject: ?string, period: ?string, view: ?string, metrics: array<int, ReportMetric>, summary: array<int, array{label: string, value: float, strong: bool, note: ?string}>, summary_title: string, breakdowns: array<int, ReportBreakdown>, charts: array<int, ReportChart>}
     */
    private function overview(ReportDefinition $definition, ReportFilters $filters): array
    {
        return [
            'subject' => $definition->subject($filters),
            'period' => $definition->periodLabel($filters, onScreen: false),
            'view' => $filters->view === null ? null : ($definition->views()[$filters->view] ?? null),
            'metrics' => $definition->metrics($filters),
            'summary' => $definition->summary($filters),
            'summary_title' => $definition->summaryTitle(),
            'breakdowns' => array_values(array_filter($definition->breakdowns($filters), fn (ReportBreakdown $breakdown): bool => ! $breakdown->isEmpty())),
            // Change over time has no grouped table of its own, so the files draw it from the chart.
            'charts' => array_values(array_filter(
                $definition->charts($filters),
                fn (ReportChart $chart): bool => $chart->overTime && ! $chart->isEmpty(),
            )),
        ];
    }

    /**
     * @param  Collection<int, ReportColumn>  $columns
     * @return array<string, string> label => formatted sum, for the columns marked ->sum()
     */
    public function totals(Collection $columns, iterable $rows, bool $onScreen = false): array
    {
        $rows = collect($rows);

        return $columns
            ->filter(fn (ReportColumn $column): bool => $column->summed)
            ->mapWithKeys(fn (ReportColumn $column): array => [
                $column->label => ReportFormatter::screen(
                    $column,
                    $rows->sum(fn (array $row): float => (float) ($row[$column->key] ?? 0)),
                    $onScreen,
                ),
            ])
            ->all();
    }

    public function audit(Request $request, string $format, string $type): void
    {
        $this->auditLogs->record('report_exported', self::class, null, [
            'format' => $format,
            'type' => $type,
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'supplier_id' => $request->query('supplier_id'),
            'product_id' => $request->query('product_id'),
            'view' => $request->query('view'),
        ], $request);
    }

    /**
     * @return array{0: ReportDefinition, 1: ReportFilters, 2: Collection<int, ReportColumn>}
     */
    private function prepare(string $type, ?string $dateFrom, ?string $dateTo, ?int $supplierId, ?int $productId, ?string $view, bool $forExport): array
    {
        $definition = $this->definition($type);
        $filters = ReportFilters::forReport($definition, $dateFrom, $dateTo, $supplierId, $productId, $view);

        // A report about one supplier or product means nothing without one: refuse instead of writing an empty file.
        abort_if(($definition->requiresSupplier() || $definition->usesProduct()) && $definition->notice($filters) !== null, 422, (string) $definition->notice($filters));

        $columns = collect($definition->columns($filters))
            ->filter(fn (ReportColumn $column): bool => $forExport ? $column->inExport : $column->onScreen)
            ->values();

        return [$definition, $filters, $columns];
    }

    /**
     * @param  Collection<int, ReportColumn>  $columns
     * @return iterable<array<mixed>>
     */
    private function fileRows(iterable $rows, Collection $columns, bool $spreadsheet): iterable
    {
        foreach ($rows as $row) {
            yield $columns
                ->map(fn (ReportColumn $column): mixed => ReportFormatter::file($column, $row[$column->key] ?? null, $spreadsheet))
                ->all();
        }
    }

    private function sheetName(string $title): string
    {
        $name = trim(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/u', ' ', $title) ?? '');

        return mb_substr($name !== '' ? $name : 'Report', 0, 31);
    }
}
