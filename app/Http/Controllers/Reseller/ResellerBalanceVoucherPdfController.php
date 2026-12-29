<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        // Like the Vouchers page: an applicant who is signed in but not (or no longer) approved gets nothing.
        abort_unless($reseller->isApprovedReseller(), 403);

        // Looked up here, after the portal's domain chose the company: route model binding
        // runs before that and would find nothing (audit SEC-18).
        $voucher = ResellerBalanceVoucher::query()->where('company_id', $company->getKey())->findOrFail($voucher);

        abort_unless((int) $voucher->customer_id === (int) $reseller->getKey(), 404);

        return response(self::pdf($voucher, $reseller, $company), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="voucher-'.$voucher->voucher_number.'.pdf"',
        ]);
    }

    /** The voucher drawn as a PDF: here and in the StorX panel's API. The caller has checked that it is the reseller's own. */
    public static function pdf(ResellerBalanceVoucher $voucher, Customer $reseller, Company $company): string
    {
        $voucher->loadMissing('order');

        $html = view('reseller.balance-voucher-pdf', [
            'voucher' => $voucher,
            'reseller' => $reseller,
            'company' => app(CompanySettingsService::class)->profile(),
            'currency' => $company->currency ?: 'BDT',
        ])->render();

        return BanglaPdf::render($html, (string) $voucher->voucher_number);
    }
}
