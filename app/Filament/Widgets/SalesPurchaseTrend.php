<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Services\ReportService;
use Filament\Widgets\ChartWidget;

class SalesPurchaseTrend extends ChartWidget
{
    use GuardsWidgetRendering;

    /** @var int|string|array<string, int|string> */
    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    protected ?string $maxHeight = '260px';

    public function getHeading(): ?string
    {
        return __('Sales and purchases, last 6 months');
    }

    protected function getData(): array
    {
        $rows = app(ReportService::class)->monthlySalesAndPurchases();

        return [
            'datasets' => [
                [
                    'label' => __('Sales'),
                    'data' => $rows->pluck('sales')->all(),
                    'borderColor' => '#2a78d6',
                    'backgroundColor' => '#2a78d6',
                    'borderRadius' => 4,
                ],
                [
                    'label' => __('Purchases'),
                    'data' => $rows->pluck('purchases')->all(),
                    'borderColor' => '#eb6834',
                    'backgroundColor' => '#eb6834',
                    'borderRadius' => 4,
                ],
            ],
            'labels' => $rows->pluck('label')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
