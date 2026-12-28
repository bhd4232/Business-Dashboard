<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierWebhookLog;
use App\Support\BanglaDigits;
use App\Support\ModuleGuard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CourierHealthWidget extends StatsOverviewWidget
{
    use GuardsWidgetRendering;

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return Schema::hasTable('courier_bookings')
            && Schema::hasColumn('courier_providers', 'sync_failure_count')
            && (Auth::user()?->hasPermission('sales.view') ?? false);
    }

    /**
     * Keep the overview dense on both phone and desktop while retaining
     * Filament's native responsive grid implementation.
     *
     * @return array<string, int>
     */
    protected function getColumns(): array
    {
        return [
            'default' => 2,
            'lg' => 4,
        ];
    }

    protected function getHeading(): ?string
    {
        return __('Courier Health');
    }

    /** The courier dashboard shows only what needs a look; the home dashboard shows all four. */
    public bool $problemsOnly = false;

    /** @return array{active: int, stale: int, failedWebhooks: int, failingProviders: int} */
    protected static function counts(): array
    {
        $active = CourierBooking::query()
            ->whereIn('status', CourierBooking::ACTIVE_STATUSES)
            ->count();

        $stale = CourierBooking::query()
            ->whereIn('status', CourierBooking::ACTIVE_STATUSES)
            ->where('created_at', '<=', now()->subDays(CourierProvider::MONITORING_DEFAULTS['stale_after_days']))
            ->count();

        $failedWebhooks = CourierWebhookLog::query()
            ->where('status', 'failed')
            ->where('updated_at', '>=', now()->subDay())
            ->count();

        $failingProviders = CourierProvider::query()
            ->where('is_active', true)
            ->where('sync_failure_count', '>', 0)
            ->count();

        return compact('active', 'stale', 'failedWebhooks', 'failingProviders');
    }

    public static function hasProblems(): bool
    {
        return static::canView() && ModuleGuard::run('admin.courier.health', function (): bool {
            $counts = static::counts();

            return $counts['stale'] + $counts['failedWebhooks'] + $counts['failingProviders'] > 0;
        }, false);
    }

    protected function getStats(): array
    {
        ['active' => $active, 'stale' => $stale, 'failedWebhooks' => $failedWebhooks, 'failingProviders' => $failingProviders] = static::counts();

        $stats = [
            Stat::make(__('Active Deliveries'), BanglaDigits::number($active))
                ->icon(Heroicon::OutlinedTruck)
                ->color('info'),
            Stat::make(__('Stale Bookings'), BanglaDigits::number($stale))
                ->icon(Heroicon::OutlinedClock)
                ->color($stale > 0 ? 'warning' : 'success'),
            Stat::make(__('Failed Webhooks (24h)'), BanglaDigits::number($failedWebhooks))
                ->icon(Heroicon::OutlinedBolt)
                ->color($failedWebhooks > 0 ? 'danger' : 'success'),
            Stat::make(__('Providers With Sync Errors'), BanglaDigits::number($failingProviders))
                ->icon(Heroicon::OutlinedSignal)
                ->color($failingProviders > 0 ? 'danger' : 'success'),
        ];

        if (! $this->problemsOnly) {
            return $stats;
        }

        return array_values(array_filter([
            $stale > 0 ? $stats[1] : null,
            $failedWebhooks > 0 ? $stats[2] : null,
            $failingProviders > 0 ? $stats[3] : null,
        ]));
    }
}
