<?php

namespace App\Services;

use App\Models\Company;
use App\Support\TradeReportFormat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The Trade Portal report files: the PDF (in English, A4, landscape for wide
 * reports) and the Excel file (amounts as numbers, so they can be added up
 * there), built from TradeReportService for the open company. One maker for
 * the web download (TradeReportDownloadController) and the app's Manager
 * portal (/api/v1/app/office/trade/reports/...), so both hand out the same
 * file.
 */
class TradeReportFileService
{
    public function __construct(private readonly TradeReportService $reports) {}

    /**
     * The PDF file. DomPDF cannot shape Bangla (vowel signs land in the wrong
     * place), so the file is always in English; the language is put back after.
     *
     * @return array{filename: string, content: string}
     */
    public function pdf(string $report, ?string $from, ?string $to, ?Company $company): array
    {
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            $data = $this->reports->build($report, $from, $to);
            $content = Pdf::loadView('trade.reports.pdf', ['report' => $data, 'company' => $company])
                ->setPaper('a4', count($data['columns']) > 6 ? 'landscape' : 'portrait')
                ->output();

            return ['filename' => $this->filename($report, $data).'.pdf', 'content' => $content];
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * The Excel file, written to a temporary path (the caller sends it and
     * deletes it).
     *
     * @return array{filename: string, path: string}
     */
    public function excel(string $report, ?string $from, ?string $to, ?Company $company): array
    {
        $data = $this->reports->build($report, $from, $to);
        $path = tempnam(sys_get_temp_dir(), 'trade-report-');
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();

        $writer->addRow(Row::fromValues([trim($company?->name.' — '.$data['title'])], $bold));
        $writer->addRow(Row::fromValues([$data['period']]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(array_column($data['columns'], 'label'), $bold));

        foreach ($data['rows'] as $row) {
            $writer->addRow(Row::fromValues(array_map(fn (array $column) => TradeReportFormat::excel($row[$column['key']] ?? null, $column['type']), $data['columns'])));
        }

        if ($data['totals']) {
            $writer->addRow(Row::fromValues(array_map(fn (array $column) => TradeReportFormat::excel($data['totals'][$column['key']] ?? null, $column['type']), $data['columns']), $bold));
        }

        foreach ($data['notes'] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->close();

        return ['filename' => $this->filename($report, $data).'.xlsx', 'path' => $path];
    }

    /** @param  array<string, mixed>  $data */
    protected function filename(string $report, array $data): string
    {
        return Str::slug(TradeReportService::REPORTS[$report][0].' '.$data['period']);
    }
}
