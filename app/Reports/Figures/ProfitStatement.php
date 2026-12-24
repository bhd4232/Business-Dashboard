<?php

namespace App\Reports\Figures;

use App\Support\MoneyFormatter;

/**
 * The profit and loss of a period as the lines of a statement, from SalesFigures::totals(). The Sales
 * report and the Business summary print the same lines.
 */
final class ProfitStatement
{
    /**
     * @param  array<string, mixed>  $totals
     * @return array<int, array{label: string, value: float, strong: bool, note: ?string}>
     */
    public static function lines(array $totals): array
    {
        if ($totals['all_orders'] === 0 && $totals['expenses'] === 0.0) {
            return [];
        }

        $line = fn (string $label, float $value, bool $strong = false, ?string $note = null): array => [
            'label' => $label, 'value' => $value, 'strong' => $strong, 'note' => $note,
        ];

        $lines = [
            $line(__('Sales of products, delivery and packaging (before VAT)'), $totals['revenue']),
            $line(__('Less: cost of the products'), $totals['cogs']),
            $line(__('Less: courier, COD and other order costs'), $totals['order_cost']),
        ];

        if ($totals['commission'] > 0) {
            $lines[] = $line(__('Less: reseller commission'), $totals['commission']);
        }

        $lines[] = $line(__('Profit from sales'), $totals['gross_profit'], true);
        $lines[] = $line(__('Less: other expenses'), $totals['expenses'], false, implode(' ', array_filter([
            $totals['supplier_expenses'] > 0
                ? __(':amount paid for suppliers is not counted here.', ['amount' => MoneyFormatter::currency($totals['supplier_expenses'])])
                : null,
            $totals['reseller_payouts'] > 0
                ? __(':amount paid to resellers is not counted here: their profit is already taken off above.', ['amount' => MoneyFormatter::currency($totals['reseller_payouts'])])
                : null,
        ])) ?: null);
        $lines[] = $line(__('Less: loss on returned and cancelled orders'), $totals['loss']);
        $lines[] = $line($totals['net_profit'] >= 0 ? __('Net profit') : __('Net loss'), abs($totals['net_profit']), true);

        return $lines;
    }
}
