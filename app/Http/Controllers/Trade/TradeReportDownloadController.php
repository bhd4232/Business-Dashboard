<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Services\CompanyContext;
use App\Services\TradeReportFileService;
use App\Services\TradeReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET trade/reports/{report}/download/{format}?from=&to=: a Trade Portal
 * report as a print page in the portal's language (format "print": the
 * browser prints it or saves it as a PDF, with Bangla drawn correctly), a PDF
 * file in English (A4, landscape for wide reports), or an Excel file (amounts
 * as numbers, so they can be added up there). Same data as the screen
 * (TradeReportService), for the open company only. The PDF and Excel files
 * come from TradeReportFileService, which the app's Manager portal uses too.
 */
class TradeReportDownloadController extends Controller
{
    public function __invoke(Request $request, string $report, string $format, TradeReportService $reports, TradeReportFileService $files): Response
    {
        abort_unless($request->user()?->hasPermission('trade.reports'), 403);
        abort_unless(array_key_exists($report, TradeReportService::REPORTS), 404);

        $company = app(CompanyContext::class)->company();
        $from = $request->query('from');
        $to = $request->query('to');

        if ($format === 'xlsx') {
            $file = $files->excel($report, $from, $to, $company);

            return response()->download($file['path'], $file['filename'], ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
        }

        if ($format === 'print') {
            return response()->view('trade.reports.print', ['report' => $reports->build($report, $from, $to), 'company' => $company]);
        }

        // The PDF file is in English (the PDF engine cannot shape Bangla); the rest of this request stays English too.
        app()->setLocale('en');
        $file = $files->pdf($report, $from, $to, $company);

        return response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$file['filename'].'"',
        ]);
    }
}
