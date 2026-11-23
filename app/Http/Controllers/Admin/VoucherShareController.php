<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Services\CompanySettingsService;
use App\Services\VoucherShareService;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page a shared debit voucher link opens (owner request 2026-11-20): a signed URL, so no login, that shows the
 * voucher as a PDF while it waits to be paid. Once it is paid, rejected, cancelled or removed the link only says so.
 */
class VoucherShareController extends Controller
{
    public function __invoke(Request $request, string $voucher, VoucherShareService $shares, CompanySettingsService $settings): Response
    {
        $lang = $request->query('lang');

        if (in_array($lang, ['en', 'bn'], true)) {
            app()->setLocale($lang);
            Carbon::setLocale($lang);
        }

        $record = Voucher::withoutGlobalScopes()->withTrashed()->find((int) $voucher);

        abort_unless($record && $record->isDebit(), 404);

        if (! $shares->isShareable($record)) {
            return response()->view('vouchers.share-closed', ['reason' => $shares->closedReason($record), 'voucher' => $record], 410);
        }

        $record->load(['supplier', 'customer', 'account', 'expenseCategory', 'submitter', 'company']);

        $html = view('vouchers.share-pdf', [
            'voucher' => $record,
            'company' => $settings->profile($record->company),
            'currency' => $record->company?->currency ?: 'BDT',
            'to' => $shares->payTo($record),
        ])->render();

        return response(BanglaPdf::render($html, (string) $record->voucher_number), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="voucher-'.$record->voucher_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
