<?php

namespace App\Filament\Resources\InvestmentProjects;

use App\Models\InvestmentProject;
use App\Models\ProjectProfitReport;
use App\Services\Investment\ProfitShareReportService;
use App\Support\ImsNumbers;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The profit share report form (owner 2026-11-25), shared by "Profit share
 * report", "Share profit with investors" and "Confirm Settlement" (owner
 * 2026-12-13: confirming opens this form first). Purchase lines, selling
 * amount and local expenses are typed; gross and net profit, the investors'
 * pool, the rate per lakh and every investor's profit are worked out live by
 * ProfitShareReportService, the same figures the settlement then uses.
 */
class ProfitReportForm
{
    /** @return array<int, mixed> */
    public static function components(InvestmentProject $project): array
    {
        $lines = fn (string $name, string $label, int $defaultItems): Repeater => Repeater::make($name)->label($label)
            ->schema([
                TextInput::make('label')->label(__('Details'))->hiddenLabel()->maxLength(255),
                TextInput::make('amount')->label(__('Amount BDT'))->hiddenLabel()->numeric()->minValue(0)->prefix('৳')->live(debounce: 500),
            ])->table([
                TableColumn::make(__('Details')),
                TableColumn::make(__('Amount BDT'))->width('12rem'),
            ])->addActionLabel(__('Add a line'))->defaultItems($defaultItems)->reorderable()->live();

        return [
            TextInput::make('machine_name')->label(__('Machine / goods name'))->maxLength(255),
            $lines('purchase_items', __('Purchase (what the investors\' money bought)'), 1),
            TextInput::make('selling_amount')->label(__('Selling amount'))->numeric()->minValue(0)->prefix('৳')->required()->live(debounce: 500),
            $lines('local_items', __('Local BD expenses'), 0),
            Section::make(__('Worked out for you'))
                ->schema(fn (Get $get): array => self::summary($project, $get)),
        ];
    }

    /** @return array<string, mixed> */
    public static function fill(InvestmentProject $project): array
    {
        $report = $project->profitReport;

        return [
            'machine_name' => $report?->machine_name,
            'purchase_items' => $report?->purchase_items ?: [['label' => '', 'amount' => null]],
            'selling_amount' => $report?->selling_amount,
            'local_items' => $report?->local_items ?? [],
        ];
    }

    /** Saves the typed report of the project (lines with no details are left out). */
    public static function save(InvestmentProject $project, array $data): ProjectProfitReport
    {
        $report = ProjectProfitReport::query()->updateOrCreate(
            ['project_id' => $project->getKey()],
            ['company_id' => $project->company_id, ...self::values($data)],
        );

        $project->unsetRelation('profitReport');

        return $report;
    }

    /** @return array<string, mixed> */
    protected static function values(array $data): array
    {
        $clean = fn (?array $items): array => collect($items ?? [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['label'] ?? null))
            ->map(fn (array $item): array => ['label' => trim((string) $item['label']), 'amount' => round((float) ($item['amount'] ?? 0), 2)])
            ->values()->all();

        return [
            'machine_name' => filled($data['machine_name'] ?? null) ? trim((string) $data['machine_name']) : null,
            'purchase_items' => $clean($data['purchase_items'] ?? []),
            'selling_amount' => round((float) ($data['selling_amount'] ?? 0), 2),
            'local_items' => $clean($data['local_items'] ?? []),
        ];
    }

    /** @return array<int, Text> */
    protected static function summary(InvestmentProject $project, Get $get): array
    {
        $state = ['machine_name' => $get('machine_name'), 'purchase_items' => $get('purchase_items'), 'selling_amount' => $get('selling_amount'), 'local_items' => $get('local_items')];

        return collect(self::summaryLines($project, $state))
            ->map(fn (array $line): Text => Text::make($line['text'])
                ->weight($line['bold'] ? 'bold' : null)
                ->color($line['danger'] ? 'danger' : null))
            ->all();
    }

    /**
     * The worked-out lines for the typed state: totals, profit, the investors'
     * share, the rate per lakh, then one line per investor.
     *
     * @param  array<string, mixed>  $state
     * @return list<array{text: string, bold: bool, danger: bool}>
     */
    public static function summaryLines(InvestmentProject $project, array $state): array
    {
        $service = app(ProfitShareReportService::class);
        $figures = $service->figures($project, new ProjectProfitReport(self::values($state)));
        $line = fn (string $text, bool $bold = false, bool $danger = false): array => ['text' => $text, 'bold' => $bold, 'danger' => $danger];

        $lines = [
            $line(__('Purchase total: :amount', ['amount' => ImsNumbers::money($figures['purchase_total'])])),
            $line(__('Gross profit: :amount (:percent)', ['amount' => ImsNumbers::money($figures['gross']), 'percent' => ImsNumbers::percent($figures['gross_percent'])])),
            $line(__('Local BD expenses: :amount', ['amount' => ImsNumbers::money($figures['local_total'])])),
            $line(__('Net profit: :amount (:percent)', ['amount' => ImsNumbers::money($figures['net']), 'percent' => ImsNumbers::percent($figures['net_percent'])]), true),
            $line(__('Investors\' share (:percent): :amount', ['percent' => ImsNumbers::percent($figures['investor_percent']), 'amount' => ImsNumbers::money($figures['pool'])]), true),
            $line(__('Rate per lakh: :amount', ['amount' => ImsNumbers::money($figures['rate_per_lac'])])),
        ];

        if ($figures['net'] < 0) {
            $lines[] = $line(__('Loss: :amount. Investors get no profit; no capital is cut.', ['amount' => ImsNumbers::money($figures['loss'])]), false, true);
        }

        foreach ($service->lines($project, (int) $figures['rate_per_lac']) as $investor) {
            $lines[] = $line(__(':name — invested :amount, profit :profit', [
                'name' => $investor['name'],
                'amount' => ImsNumbers::money($investor['amount']),
                'profit' => ImsNumbers::money($investor['profit']),
            ]));
        }

        return $lines;
    }
}
