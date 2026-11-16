<?php

namespace App\Filament\Resources\Purchases\Support;

use App\Models\Purchase;
use App\Support\MoneyFormatter;
use App\Support\ModuleGuard;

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
            $openStatuses = array_values(array_diff(Purchase::FLOW, [Purchase::STATUS_RECEIVED]));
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
                ['label' => __('Open purchases'), 'value' => number_format($open), 'note' => __('Draft + in transit'), 'tone' => $open > 0 ? 'warn' : 'plain'],
                ['label' => __('Received this month'), 'value' => number_format($received), 'note' => __('This month'), 'tone' => $received > 0 ? 'ok' : 'plain'],
                ['label' => __('Owed to suppliers'), 'value' => MoneyFormatter::currency($owed, 'BDT'), 'note' => __('Supplier payable'), 'tone' => $owed > 0 ? 'warn' : 'plain'],
                ['label' => __('Landed cost pending'), 'value' => MoneyFormatter::currency($pendingLanded, 'BDT'), 'note' => __('Not received yet'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
