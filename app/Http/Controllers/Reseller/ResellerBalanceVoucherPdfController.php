<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * A reseller downloads one of their own vouchers (the receipt of a
 * zero-condition order the store paid from their balance) as a PDF. Only the
 * voucher's own reseller, in the portal's company, can open it. Drawn by mPDF
 * in the bundled Anek Bangla font (as the order summary card PDF), so the
 * PDF follows the portal's language and Bangla names and the taka sign print
 * correctly (dompdf showed them as empty boxes until 2026-11-15).
 */
class ResellerBalanceVoucherPdfController extends Controller
{
    public function __invoke(Request $request, string $voucher): Response
    {
        $reseller = Auth::guard('customer')->user();

        $company = app(CompanyContext::class)->company();

        abort_unless($reseller instanceof Customer && $company !== null, 404);

        // Looked up here, after the portal's domain chose the company: route model binding
        // runs before that and would find nothing (audit SEC-18).
        $voucher = ResellerBalanceVoucher::query()->where('company_id', $company->getKey())->findOrFail($voucher);

        abort_unless((int) $voucher->customer_id === (int) $reseller->getKey(), 404);

        $voucher->loadMissing('order');

        $html = view('reseller.balance-voucher-pdf', [
            'voucher' => $voucher,
            'reseller' => $reseller,
            'company' => app(CompanySettingsService::class)->profile(),
            'currency' => $company->currency ?: 'BDT',
        ])->render();

        $temp = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temp);
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A5',
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 14,
            'tempDir' => $temp,
            'fontDir' => array_merge($defaults['fontDir'], [resource_path('fonts/anek-bangla')]),
            'fontdata' => $fonts['fontdata'] + [
                // useOTL: the font's own OpenType rules join the Bangla letters.
                'anekbangla' => ['R' => 'AnekBangla-Regular.ttf', 'B' => 'AnekBangla-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'anekbangla',
            'default_font_size' => 10,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'useSubstitutions' => false,
        ]);
        $pdf->SetTitle((string) $voucher->voucher_number);
        $pdf->WriteHTML($html);

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="voucher-'.$voucher->voucher_number.'.pdf"',
        ]);
    }
}
