<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Services\ResellerOrderImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Many cash-on-delivery orders from one CSV file, as the portal's "Upload orders (CSV)": all or nothing, rows with
 * the same phone make one order, and every order goes through the placement service. The same file twice within ten
 * minutes is refused by the service; the same Idempotency-Key gets the first answer.
 */
class OrderImportController extends ResellerApiController
{
    public function __construct(protected ResellerOrderImportService $imports) {}

    public function template(): Response
    {
        return response($this->imports->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders-template.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** 422 `errors.file`: one line per wrong row, and nothing was made. */
    public function import(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:256', 'mimetypes:text/csv,text/plain,application/csv,text/x-csv,application/vnd.ms-excel']]);
        $reseller = $this->reseller($request);
        $contents = (string) $request->file('file')->get();

        return $this->once($request, 'order-import', fn (): array => ['orders' => $this->imports->import($reseller, $contents)]);
    }
}
