<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CompanySettingsService;
use App\Services\ReportExportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Self-contained printable HTML (open in a tab, print or Save as PDF from the
 * browser). Browser text rendering handles Bangla correctly, which dompdf
 * does not.
 */
class ReportPrintController extends Controller
{
    public function __invoke(
        string $type,
        Request $request,
        ReportExportService $exports,
        CompanySettingsService $settings,
    ): View {
        abort_unless($request->user()?->canExportReports(), 403);

        $exports->definition($type);
        $exports->audit($request, 'print', $type);

        $printable = $exports->printable(
            $type,
            $request->query('date_from'),
            $request->query('date_to'),
            $request->integer('supplier_id') ?: null,
            $request->integer('product_id') ?: null,
            $request->query('view'),
        );

        return view('reports.print', [
            ...$printable,
            'title' => implode(' — ', array_filter([$exports->definition($type)->title(), $printable['subject']])),
            'company' => $settings->profile(),
            'summaryTitle' => $printable['summary_title'],
            'autoPrint' => $request->query('print') === '1',
        ]);
    }
}
