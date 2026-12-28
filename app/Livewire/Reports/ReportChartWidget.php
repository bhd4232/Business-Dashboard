<?php

namespace App\Livewire\Reports;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Reports\ReportChart;
use App\Support\InfoTip;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/**
 * One chart of a report (App\Reports\ReportChart as an array). It lives outside app/Filament/Widgets so
 * the dashboard does not pick it up as a widget of its own.
 */
class ReportChartWidget extends ChartWidget
{
    use GuardsWidgetRendering;

    protected static bool $isLazy = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $chart = [];

    protected ?string $maxHeight = '320px';

    public function getHeading(): string|Htmlable|null
    {
        return InfoTip::heading((string) ($this->chart['title'] ?? ''), $this->chart['hint'] ?? null);
    }

    protected function getType(): string
    {
        return (string) ($this->chart['type'] ?? 'bar');
    }

    protected function getData(): array
    {
        $isLine = $this->getType() === 'line';
        $isDoughnut = $this->getType() === 'doughnut';

        return [
            'labels' => $this->chart['labels'] ?? [],
            'datasets' => array_map(function (array $series) use ($isLine, $isDoughnut): array {
                $colour = $series['color'];

                return [
                    'label' => $series['label'],
                    'data' => $series['data'],
                    'borderColor' => $isDoughnut ? '#ffffff' : $colour,
                    // A doughnut colours each slice; a line keeps a faint area of its own colour; bars take one
                    // colour, or one each.
                    'backgroundColor' => match (true) {
                        $isDoughnut => is_array($colour) ? $colour : array_slice(ReportChart::PALETTE, 0, count($series['data'])),
                        $isLine => $colour.'26',
                        default => $colour,
                    },
                    'borderWidth' => $isLine ? 2 : ($isDoughnut ? 2 : 0),
                    'borderRadius' => $isLine || $isDoughnut ? 0 : 4,
                    'maxBarThickness' => 34,
                    'tension' => 0.3,
                    'fill' => $isLine,
                    'pointRadius' => 3,
                ];
            }, $this->chart['series'] ?? []),
        ];
    }

    protected function getOptions(): array
    {
        $options = [
            'maintainAspectRatio' => false,
            'plugins' => ['legend' => ['display' => $this->getType() === 'doughnut' || count($this->chart['series'] ?? []) > 1]],
        ];

        if ($this->getType() === 'doughnut') {
            return $options;
        }

        if ($this->chart['horizontal'] ?? false) {
            // Every bar keeps its name: Chart.js would otherwise drop every other one in a narrow chart.
            return [...$options, 'indexAxis' => 'y', 'scales' => ['x' => ['beginAtZero' => true], 'y' => ['ticks' => ['autoSkip' => false]]]];
        }

        return [...$options, 'scales' => ['y' => ['beginAtZero' => true]], 'interaction' => ['mode' => 'index', 'intersect' => false]];
    }
}
