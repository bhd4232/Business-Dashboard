<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\CompanySettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PurchaseDocumentController extends Controller
{
    public const TYPES = ['pi', 'ci', 'pl'];

    /** Paper of each document, as on the supplier's own papers: the PI and CI print on Letter, the Packing List on A4. */
    public const PAPER = ['pi' => 'letter', 'ci' => 'letter', 'pl' => 'a4'];

    public function __invoke(Purchase $purchase, string $type, Request $request, CompanySettingsService $settings): Response
    {
        abort_unless(in_array($type, self::TYPES, true), 404);
        abort_unless($request->user()?->canPerformModelAbility('view', Purchase::class), 403);

        $purchase->load(['company', 'supplier', 'items.product', 'lcFile']);

        return Pdf::loadView("purchases.documents.{$type}", [
            'purchase' => $purchase,
            'company' => $settings->profile($purchase->company),
            'companyRecord' => $purchase->company,
            'supplier' => $purchase->supplier,
            'companySignaturePath' => $settings->documentImagePath($purchase->company?->signature_path, $purchase->company),
            'supplierSignaturePath' => $settings->documentImagePath($purchase->supplier?->signature_path, $purchase->company),
        ])->setPaper(self::PAPER[$type])->stream("{$purchase->purchase_number}-{$type}.pdf");
    }
}
