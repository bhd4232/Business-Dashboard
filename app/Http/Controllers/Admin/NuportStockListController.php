<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\NuportHistoryStockService;
use App\Support\CsvSafe;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The full list behind the "Stock for imported orders" preview (owner request 2026-12-06): every product, its stock now,
 * the pieces the old Nuport orders take and what is left. The notification can only show the first few, so the whole
 * list opens in a spreadsheet. It only reads: nothing is saved.
 */
class NuportStockListController extends Controller
{
    public function __invoke(Request $request, NuportHistoryStockService $stock): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user?->canPerformModelAbility('create', Order::class) && $user->canPerformModelAbility('update', Order::class), 403);

        $rows = $stock->listRows($stock->plan($request->boolean('gross')));

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            // A byte-order mark, so a spreadsheet reads Bangla product names correctly.
            fwrite($handle, "\u{FEFF}");
            fputcsv($handle, [__('SKU'), __('Product'), __('Stock now'), __('Pieces in the old orders'), __('Stock after'), __('What happens')]);

            foreach ($rows as $row) {
                fputcsv($handle, CsvSafe::row($row));
            }

            fclose($handle);
        }, 'imported-orders-stock-list.csv', ['Content-Type' => 'text/csv']);
    }
}
