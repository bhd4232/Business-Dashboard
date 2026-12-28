<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CompanySettingsService;
use App\Services\ReportExportService;
use App\Support\BanglaPdf;
use App\Support\MemoryLimit;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report as a PDF for management: figures, profit and loss, grouped tables and the list. mPDF draws it,
 * so Bangla and the taka sign print correctly.
 */
class ReportPdfController extends Controller
{
    public function __invoke(
        string $type,
        Request $request,
        ReportExportService $exports,
        CompanySettingsService $settings,
    ): Response {
        abort_unless($request->user()?->canExportReports(), 403);

        $exports->definition($type);
        $exports->audit($request, 'pdf', $type);

        // mPDF draws a few hundred rows in about 200 MB on top of the app, too close to the web server's limit.
        MemoryLimit::atLeast();

        $data = $exports->pdfData(
            $type,
            $request->query('date_from'),
            $request->query('date_to'),
            $request->integer('supplier_id') ?: null,
            $request->integer('product_id') ?: null,
            $request->query('view'),
        );

        $html = view('reports.pdf', [...$data, 'company' => $settings->profile()])->render();

        // use_kwt keeps a heading with the table under it (keep-with-table in the view), not alone at a page's foot.
        return response(BanglaPdf::render($html, $data['title'], 'A4-L', ['use_kwt' => true]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$data['filename'].'"',
        ]);
    }
}
