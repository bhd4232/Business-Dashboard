<?php

namespace App\Filament\Resources\Purchases\Support;

use App\Models\Purchase;
use App\Support\BanglaDigits;
use App\Support\ModuleGuard;
use App\Support\MoneyFormatter;

/**
 * The four approved Purchases list facts: open, received this month, supplier
 * payable and landed cost still waiting for receipt.
 */
class PurchaseListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.purchases.kpi', function (): array {
            $openStatuses = Purchase::ALL_OPEN_FLOW_STATUSES;
            $openStatuses[] = Purchase::STATUS_DRAFT;

            $open = Purchase::query()
                ->whereIn('status', $openStatuses)
                ->count();

            $received = Purchase::query()
                ->where('status', Purchase::STATUS_RECEIVED)
                ->whereBetween('updated_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count();

            $owed = (float) Purchase::query()
                ->where('status', '!=', Purchase::STATUS_CANCELLED)
                ->sum('due_amount');

            $pendingLanded = Purchase::query()
                ->whereIn('status', $openStatuses)
                ->get()
                ->sum(fn (Purchase $purchase): float => $purchase->landedCostTotal());

            return [
                ['label' => __('Open purchases'), 'value' => BanglaDigits::numberFormat($open), 'note' => __('Draft + in transit'), 'tone' => $open > 0 ? 'warn' : 'plain'],
                ['label' => __('Received this month'), 'value' => BanglaDigits::numberFormat($received), 'note' => __('This month'), 'tone' => $received > 0 ? 'ok' : 'plain'],
                ['label' => __('Owed to suppliers'), 'value' => MoneyFormatter::screenCurrency($owed, 'BDT'), 'note' => __('Supplier payable'), 'tone' => $owed > 0 ? 'warn' : 'plain'],
                ['label' => __('Landed cost pending'), 'value' => MoneyFormatter::screenCurrency($pendingLanded, 'BDT'), 'note' => __('Not received yet'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
