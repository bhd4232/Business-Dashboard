<?php

namespace App\Filament\Reseller\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Filament\Reseller\Concerns\GuardsApprovedResellerWidget;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\Withdrawals;
use App\Models\Order;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/**
 * The reseller dashboard's stat cards, laid out like the ERP dashboard's
 * "Business Overview" (Filament's own stats widget: 2 cards a row on a phone,
 * 4 on a computer): the balances first, then this month against the same days
 * of last month. The figures are worked out by the Dashboard page from the
 * signed-in reseller's own records and handed in; the widget only draws them.
 * Embedded with @livewire() (the portal has no widget area of its own).
 */
class ResellerOverview extends StatsOverviewWidget
{
    use GuardsApprovedResellerWidget;
    use GuardsWidgetRendering;

    /** Drawn at once: the page needs these cards in its first response. */
    protected static bool $isLazy = false;

    /** @var array{pending: float, earned: float, withdrawn: float, in_process: float, available: float} */
    public array $balances = ['pending' => 0.0, 'earned' => 0.0, 'withdrawn' => 0.0, 'in_process' => 0.0, 'available' => 0.0];

    /** @var array<string, array{value: float|int, delta: int|null, spark: list<float|int>}> */
    public array $kpis = [];

    public int $waiting = 0;

    public int $pendingOrders = 0;

    public string $currency = 'BDT';

    protected function getColumns(): array
    {
        return [
            'default' => 2,
            'lg' => 4,
        ];
    }

    public function getSectionContentComponent(): Component
    {
        // The explanation sits in an ⓘ beside the title, not as a grey line under it.
        return parent::getSectionContentComponent()
            ->heading(InfoTip::heading(__('Overview'), __('Your balance and this month so far')));
    }

    protected function getStats(): array
    {
        $money = fn (float|int $amount): string => MoneyFormatter::screenCurrency((float) $amount, $this->currency);

        $stats = [
            Stat::make(__('Available to withdraw'), $money($this->balances['available']))
                ->icon(Heroicon::OutlinedWallet)
                ->color($this->balances['available'] < 0 ? 'danger' : 'success')
                ->extraAttributes($this->balances['available'] < 0 ? ['class' => 'rp-stat-negative'] : [])
                ->url(Withdrawals::getUrl()),
            Stat::make(__('Pending profit'), $money($this->balances['pending']))
                ->icon(Heroicon::OutlinedClock)
                ->color('warning')
                ->url(Earnings::getUrl()),
            Stat::make(__('Withdrawal in process'), $money($this->balances['in_process']))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('info')
                ->url(Withdrawals::getUrl()),
            Stat::make(__('Total withdrawn'), $money($this->balances['withdrawn']))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->url(Withdrawals::getUrl()),
            Stat::make(__('Waiting for delivery'), $this->waiting)
                ->icon(Heroicon::OutlinedTruck)
                ->color($this->waiting > 0 ? 'warning' : 'success')
                ->url(Orders::getUrl(['stage' => Order::STAGE_SHIPPING])),
        ];

        // Phase 1 cards: today, pending, and the last 7 days (from kpis()).
        if (isset($this->kpis['today'])) {
            $stats[] = Stat::make(__("Today's sales"), $money($this->kpis['today']['sales'] ?? 0))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('primary')
                ->description(__(':count orders today', ['count' => BanglaDigits::number($this->kpis['today']['orders'] ?? 0)]))
                ->url(Orders::getUrl());
        }

        $stats[] = Stat::make(__('Pending orders'), $this->pendingOrders)
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->color($this->pendingOrders > 0 ? 'warning' : 'success')
            ->description(__('Confirmed or processing'))
            ->url(Orders::getUrl());

        if (isset($this->kpis['last7'])) {
            $labels = $this->kpis['last7']['labels'] ?? [];
            $stats[] = Stat::make(__('Last 7 days sales'), $money($this->kpis['last7']['total'] ?? 0))
                ->icon(Heroicon::OutlinedChartBar)
                ->color('info')
                ->chart($this->kpis['last7']['sales'] ?? [])
                ->description($labels !== []
                    ? LocalTime::date(Carbon::parse($labels[0])).' - '.LocalTime::date(Carbon::parse(end($labels)))
                    : __('Last 7 days'));
        }

        foreach ([
            'orders' => [__('This month\'s orders'), Heroicon::OutlinedShoppingBag, 'primary', fn ($value): string => (string) $value],
            'sales' => [__('This month\'s sales'), Heroicon::OutlinedBanknotes, 'info', $money],
            'commission' => [__('This month\'s profit'), Heroicon::OutlinedReceiptPercent, 'success', $money],
        ] as $metric => [$label, $icon, $color, $format]) {
            $figures = $this->kpis[$metric] ?? null;

            if ($figures === null) {
                continue;
            }

            $stat = Stat::make($label, $format($figures['value']))
                ->icon($icon)
                ->color($color)
                ->chart($figures['spark']);

            // No percentage when last month has nothing to compare with.
            $delta = $figures['delta'];
            $stat->description($delta === null
                ? __('This month so far')
                : (($delta > 0 ? '+' : '').$delta.'% '.__('vs last month')));

            if ($delta !== null && $delta !== 0) {
                $stat->descriptionIcon($delta > 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
                    ->descriptionColor($delta > 0 ? 'success' : 'danger');
            }

            $stats[] = $stat;
        }

        return $stats;
    }
}
