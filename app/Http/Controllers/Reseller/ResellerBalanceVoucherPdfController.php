<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A reseller downloads one of their own vouchers (the receipt of a
 * zero-condition order the store paid from their balance) as a PDF. Only the
 * voucher's own reseller, in the portal's company, can open it. dompdf cannot
 * shape Bengali text, so the PDF is always English.
 */
class ResellerBalanceVoucherPdfController extends Controller
{
    public function __invoke(Request $request, ResellerBalanceVoucher $voucher): Response
    {
        $reseller = Auth::guard('customer')->user();

        abort_unless($reseller instanceof Customer && (int) $voucher->customer_id === (int) $reseller->getKey(), 404);

        $company = app(CompanyContext::class)->company();

        abort_unless($company !== null && (int) $voucher->company_id === (int) $company->getKey(), 404);

        app()->setLocale('en');

        $voucher->loadMissing('order');

        return Pdf::loadView('reseller.balance-voucher-pdf', [
            'voucher' => $voucher,
            'reseller' => $reseller,
            'company' => app(CompanySettingsService::class)->profile(),
            'currency' => $company->currency ?: 'BDT',
        ])->setPaper('a5')->download('voucher-'.$voucher->voucher_number.'.pdf');
    }
}
