<?php

namespace App\Filament\Resources\StorefrontCartRecords\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\StorefrontCartRecord;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StorefrontRecoveryOverview extends StatsOverviewWidget
{
    use GuardsWidgetRendering;

    protected static bool $isLazy = false;

    protected function getHeading(): ?string
    {
        return __('Checkout Recovery — Last 30 Days');
    }

    /** Two to a row on a phone, so the list below is still on the first screen. */
    protected function getColumns(): array
    {
        return ['default' => 2, 'lg' => 4];
    }

    protected function getStats(): array
    {
        $base = StorefrontCartRecord::query()
            ->where('checkout_started_at', '>=', now()->subDays(30));
        $started = (clone $base)->count();
        $open = (clone $base)->where('status', '!=', StorefrontCartRecord::STATUS_CONVERTED)->count();
        $recovered = (clone $base)->whereNotNull('recovered_at')->count();
        $revenue = (float) (clone $base)->whereNotNull('recovered_at')->sum('subtotal');
        $rate = $started > 0 ? round(($recovered / $started) * 100, 1) : 0;

        return [
            Stat::make(__('Checkout started'), BanglaDigits::numberFormat($started))
                ->icon(Heroicon::OutlinedShoppingCart),
            Stat::make(__('Still incomplete'), BanglaDigits::numberFormat($open))
                ->icon(Heroicon::OutlinedClock)
                ->color($open > 0 ? 'warning' : 'success'),
            Stat::make(__('Recovered'), BanglaDigits::numberFormat($recovered))
                ->description(__(':rate% recovery rate', ['rate' => BanglaDigits::localize((string) $rate)]))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('success'),
            Stat::make(__('Recovered revenue'), MoneyFormatter::screenCurrency($revenue))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success'),
        ];
    }
}
