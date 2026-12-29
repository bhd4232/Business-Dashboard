<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Services\ResellerShopReportService;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Phase 2: profit report for this reseller only — sales, profit
 * (commission, cancelled excluded), delivered/returned counts and the
 * return rate for this month, last month and the last 30 days. Every
 * figure is scoped to reseller_customer_id / the reseller's own
 * commission rows; no cost or base price is shown. The Earnings page
 * already had the commission history and monthly totals; this adds the
 * sales and return picture next to the profit. Own expenses and net
 * profit live on the Expenses page. The figures come from
 * ResellerShopReportService, shared with the StorX panel.
 */
class ProfitReport extends Page
{
    use ForApprovedResellers;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 17;

    protected string $view = 'filament.reseller.pages.profit-report';

    public static function getNavigationLabel(): string
    {
        return __('Profit report');
    }

    public function getTitle(): string
    {
        return __('Profit report');
    }

    /**
     * @return list<array{label: string, orders: int, sales: string, profit: string, expenses: string, return_cost: string, net_profit: string, delivered: int, returned: int, return_rate: string}>
     */
    public function periods(): array
    {
        $currency = $this->currency();
        $report = app(ResellerShopReportService::class);
        $labels = ['this_month' => __('This month'), 'last_month' => __('Last month'), 'last_30_days' => __('Last 30 days')];

        return collect($report->ranges())->map(function (array $range, string $key) use ($currency, $report, $labels): array {
            $figures = $report->figures($this->reseller(), ...$range);

            return [
                'label' => $labels[$key],
                'orders' => $figures['orders'],
                'sales' => MoneyFormatter::screenCurrency($figures['sales'], $currency),
                'profit' => MoneyFormatter::screenCurrency($figures['profit'], $currency),
                'expenses' => MoneyFormatter::screenCurrency($figures['expenses'], $currency),
                'return_cost' => MoneyFormatter::screenCurrency($figures['return_cost'], $currency),
                'net_profit' => MoneyFormatter::screenCurrency($figures['net_profit'], $currency),
                'delivered' => $figures['delivered'],
                'returned' => $figures['returned'],
                'return_rate' => $figures['return_rate'] === null ? '—' : BanglaDigits::number($figures['return_rate']).'%',
            ];
        })->values()->all();
    }
}
