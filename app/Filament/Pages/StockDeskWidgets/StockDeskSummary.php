<?php

namespace App\Filament\Pages\StockDeskWidgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Services\Inventory\StockDeskService;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * The cards above Inventory → Stock desk (Noor Solar move, step 1b part 2; the website's Home cards): today's sales with
 * the last 7 days as a line, this month net of returns, the profit and the stock value (only for people who may edit
 * products), low stock and the best sellers of the last 30 days. The numbers come from StockDeskService::summary().
 */
class StockDeskSummary extends StatsOverviewWidget
{
    use GuardsWidgetRendering;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected function getColumns(): int|array|null
    {
        return ['default' => 2, 'lg' => 3];
    }

    protected function getStats(): array
    {
        $summary = app(StockDeskService::class)->summary(Auth::user());
        $money = fn (float $amount): string => MoneyFormatter::screenCurrency($amount);

        $stats = [
            Stat::make(__('Sold today'), $money((float) $summary['today']['amount']))
                ->description(__(':units pieces in :count sales', [
                    'units' => BanglaDigits::numberFormat($summary['today']['units']),
                    'count' => BanglaDigits::numberFormat($summary['today']['count']),
                ]))
                // A week without a sale would draw a flat line across the card's text.
                ->chart(array_sum(array_column($summary['last_7_days'], 'amount')) > 0 ? array_map(fn (array $day): float => (float) $day['amount'], $summary['last_7_days']) : null)
                ->color('success'),
            Stat::make(__('Sold this month'), $money((float) $summary['month']['amount']))
                ->description(__(':units pieces after returns', ['units' => BanglaDigits::numberFormat($summary['month']['units'])]))
                ->color('primary'),
        ];

        if (app(StockDeskService::class)->seesBuyingPrices(Auth::user())) {
            $stats[] = Stat::make(__('Profit this month'), $summary['month']['profit'] === null ? '—' : $money((float) $summary['month']['profit']))
                ->description($summary['month']['profit'] === null ? __('Shown when every product sold has a buying price and every sale a price') : null)
                ->color('success');
            $stats[] = Stat::make(__('Stock value'), $money((float) $summary['stock_value']))
                ->description(__('At buying price'))
                ->color('gray');
        }

        $stats[] = Stat::make(__('Low stock'), BanglaDigits::numberFormat($summary['low_stock_count']))
            ->description(collect($summary['low_stock'])->take(3)->map(fn (array $row): string => $row['name'].' ('.BanglaDigits::number($row['stock']).')')->implode(', ') ?: null)
            ->color($summary['low_stock_count'] > 0 ? 'danger' : 'gray');
        $stats[] = Stat::make(__('Best sellers (30 days)'), $summary['top_selling'][0]['name'] ?? '—')
            ->description(collect($summary['top_selling'])->map(fn (array $row): string => $row['name'].' ('.BanglaDigits::number($row['units']).')')->implode(', ') ?: null)
            ->color('info');

        return $stats;
    }
}
