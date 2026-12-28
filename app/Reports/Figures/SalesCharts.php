<?php

namespace App\Reports\Figures;

use App\Reports\ReportChart;

/**
 * The totals of a period as pictures, from SalesFigures::totals(): the Sales report and the Business
 * summary draw the same two.
 */
final class SalesCharts
{
    /**
     * Sales next to what they cost, and what was left. Cost and profit need the cost price permission.
     *
     * @param  array<string, mixed>  $totals
     */
    public static function money(array $totals, bool $withCost): ReportChart
    {
        $net = (float) $totals['net_profit'];

        $bars = array_values(array_filter([
            [__('Sales'), $totals['revenue'], ReportChart::COLOR_BLUE],
            $withCost ? [__('Product cost'), $totals['cogs'], ReportChart::COLOR_ORANGE] : null,
            [__('Courier and order costs'), $totals['order_cost'] + $totals['commission'], ReportChart::COLOR_YELLOW],
            [__('Other expenses'), $totals['expenses'], ReportChart::COLOR_MAGENTA],
            [__('Return and cancel loss'), $totals['loss'], ReportChart::COLOR_VIOLET],
            $withCost ? [$net >= 0 ? __('Net profit') : __('Net loss'), abs($net), $net >= 0 ? ReportChart::COLOR_GREEN : ReportChart::COLOR_RED] : null,
        ]));

        return ReportChart::bar('money', $withCost ? __('Sales, costs and profit') : __('Sales and costs'))
            ->labels(array_column($bars, 0))
            ->series(__('Amount'), array_column($bars, 1), array_column($bars, 2))
            ->horizontal();
    }

    /**
     * How many orders are delivered, still on the way, returned or cancelled.
     *
     * @param  array<string, mixed>  $totals
     */
    public static function stages(array $totals): ReportChart
    {
        $colors = [
            SalesFigures::DELIVERED => ReportChart::COLOR_GREEN,
            SalesFigures::SHIPPING => ReportChart::COLOR_BLUE,
            SalesFigures::PROCESSING => ReportChart::COLOR_AQUA,
            SalesFigures::AWAITING => ReportChart::COLOR_YELLOW,
            SalesFigures::RETURNED => ReportChart::COLOR_RED,
            SalesFigures::CANCELLED => ReportChart::COLOR_VIOLET,
        ];
        $labels = array_filter(
            SalesFigures::bucketLabels(),
            fn (string $bucket): bool => $totals['buckets'][$bucket]['count'] > 0,
            ARRAY_FILTER_USE_KEY,
        );

        return ReportChart::doughnut('stages', __('Orders by stage'))
            ->labels(array_values($labels))
            ->series(
                __('Orders'),
                array_map(fn (string $bucket): int => $totals['buckets'][$bucket]['count'], array_keys($labels)),
                array_map(fn (string $bucket): string => $colors[$bucket], array_keys($labels)),
            );
    }
}
