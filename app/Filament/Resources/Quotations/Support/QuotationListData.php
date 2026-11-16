<?php

namespace App\Filament\Resources\Quotations\Support;

use App\Models\Quotation;
use App\Support\MoneyFormatter;
use App\Support\ModuleGuard;

/**
 * Four approved Quotations list facts: open, expiring this week, converted
 * this month and the value of open quotes. Figures are company-scoped.
 */
class QuotationListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.quotations.kpi', function (): array {
            $open = Quotation::query()->whereIn('status', ['draft', 'sent'])->count();
            $expiring = Quotation::query()
                ->where('status', 'sent')
                ->whereDate('valid_until', '>=', today())
                ->whereDate('valid_until', '<=', today()->addDays(7))
                ->count();
            $converted = Quotation::query()
                ->whereNotNull('converted_order_id')
                ->whereHas('convertedOrder', fn ($query) => $query->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]))
                ->count();
            $value = (float) Quotation::query()
                ->whereIn('status', ['draft', 'sent'])
                ->sum('total_amount');

            return [
                ['label' => __('Open quotations'), 'value' => number_format($open), 'note' => __('Draft + sent'), 'tone' => $open > 0 ? 'warn' : 'plain'],
                ['label' => __('Expiring this week'), 'value' => number_format($expiring), 'note' => __('Need follow-up'), 'tone' => $expiring > 0 ? 'warn' : 'plain'],
                ['label' => __('Converted this month'), 'value' => number_format($converted), 'note' => __('Orders created'), 'tone' => 'ok'],
                ['label' => __('Total value'), 'value' => MoneyFormatter::currency($value, 'BDT'), 'note' => __('Open quotes'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
