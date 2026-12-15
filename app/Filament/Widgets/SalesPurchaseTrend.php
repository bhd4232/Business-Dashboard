<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Services\ReportService;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

class SalesPurchaseTrend extends ChartWidget
{
    use GuardsWidgetRendering;

    protected ?string $heading = null;

    protected ?string $description = null;

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasPermission('sales.view') || $user->hasPermission('purchasing.view'));
    }

    public function getHeading(): ?string
    {
        return match ($this->visibleSeries()) {
            [true, true] => __('Sales vs Purchases'),
            [true, false] => __('Sales'),
            default => __('Purchases'),
        };
    }

    public function getDescription(): ?string
    {
        return match ($this->visibleSeries()) {
            [true, true] => __('Last six months confirmed sales and received purchases'),
            [true, false] => __('Last six months confirmed sales'),
            default => __('Last six months received purchases'),
        };
    }

    protected ?string $maxHeight = '17rem';

    /**
     * Which lines the signed-in user may see. Reports access opens both lines
     * (the Reports page already offers every report); otherwise each line
     * follows its own module view permission.
     *
     * @return array{0: bool, 1: bool}
     */
    protected function visibleSeries(): array
    {
        $user = Auth::user();
        $sales = $user?->hasPermission('sales.view') ?? false;
        $purchases = $user?->hasPermission('purchasing.view') ?? false;

        if (($user?->hasPermission('reports.view') ?? false) || ($user?->isSuperAdmin() ?? false)) {
            $sales = true;
            $purchases = true;
        }

        return [$sales, $purchases];
    }

    protected function getData(): array
    {
        $rows = app(ReportService::class)->monthlySalesAndPurchases();
        [$showSales, $showPurchases] = $this->visibleSeries();
        $datasets = [];

        if ($showSales) {
            $datasets[] = [
                'label' => __('Sales'),
                'data' => $rows->pluck('sales')->all(),
                'borderColor' => '#22c55e',
                'backgroundColor' => 'rgba(34, 197, 94, 0.16)',
            ];
        }

        if ($showPurchases) {
            $datasets[] = [
                'label' => __('Purchases'),
                'data' => $rows->pluck('purchases')->all(),
                'borderColor' => '#f59e0b',
                'backgroundColor' => 'rgba(245, 158, 11, 0.16)',
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
