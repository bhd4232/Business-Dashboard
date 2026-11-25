<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Models\InvestmentProject;
use App\Models\ProjectSettlement;
use App\Models\ProjectProfitReport;
use App\Services\Investment\ProfitShareReportService;
use App\Services\Investment\ProjectProfitShareService;
use App\Services\Investment\SettlementService;
use App\Support\ImsPanelLinks;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use App\Support\Lang;

class ViewInvestmentProject extends ViewRecord
{
    protected static string $resource = InvestmentProjectResource::class;

    /** @return list<string> */
    protected function unprovenCostLabels(): array
    {
        return $this->record->costItems()
            ->whereNull('purchase_id')
            ->withCount('documents')
            ->get()
            ->filter(fn ($item): bool => (int) $item->documents_count === 0)
            ->pluck('label')
            ->all();
    }

    /** Why the warning matters, in plain words. */
    public static function capitalGapMessage(InvestmentProject $project): string
    {
        $gap = (float) $project->capitalBaseGap();

        return __('Investors ৳:investors + company ৳:company = capital base ৳:base, but the landed cost is ৳:landed (:direction by ৳:gap). The profit per lakh is spread over the capital base, so it will differ from a figure worked out on the landed cost. Check the company contribution before settling.', [
            'investors' => MoneyFormatter::screenNumber($project->totalInvested()),
            'company' => MoneyFormatter::screenNumber((float) $project->company_contribution_amount),
            'base' => MoneyFormatter::screenNumber($project->totalCapitalBase()),
            'landed' => MoneyFormatter::screenNumber($project->totalLandedCost()),
            'direction' => $gap > 0 ? __('the base is higher') : __('the base is lower'),
            'gap' => MoneyFormatter::screenNumber(abs($gap)),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->button()
                ->color('primary')
                ->extraAttributes(['data-header-pinned' => true]),
            Action::make('profitReport')
                ->label(fn (): string => $this->record->profitReport ? __('Edit profit share report') : __('Profit share report'))
                ->icon('heroicon-o-document-chart-bar')
                ->color('gray')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false) && ! $this->record->settlement()->exists())
                ->modalHeading(__('Profit share report of :project', ['project' => $this->record->name]))
                ->modalDescription(__('Type every figure by hand. Profit, net profit, the investors\' share and the rate per lakh are worked out for you.'))
                ->modalWidth('3xl')
                ->fillForm(fn (): array => [
                    'machine_name' => $this->record->profitReport?->machine_name,
                    'purchase_items' => $this->record->profitReport?->purchase_items ?? [['label' => '', 'amount' => null]],
                    'selling_amount' => $this->record->profitReport?->selling_amount,
                    'local_items' => $this->record->profitReport?->local_items ?? [['label' => '', 'amount' => null]],
                ])
                ->schema([
                    TextInput::make('machine_name')->label(__('Machine / goods name'))->maxLength(255),
                    Repeater::make('purchase_items')->label(__('Purchase (what the investors\' money bought)'))
                        ->schema([
                            TextInput::make('label')->label(__('Details'))->hiddenLabel()->maxLength(255),
                            TextInput::make('amount')->label(__('Amount BDT'))->hiddenLabel()->numeric()->minValue(0)->prefix('৳'),
                        ])->table([
                            \Filament\Forms\Components\Repeater\TableColumn::make(__('Details')),
                            \Filament\Forms\Components\Repeater\TableColumn::make(__('Amount BDT'))->width('12rem'),
                        ])->addActionLabel(__('Add a line'))->defaultItems(1)->reorderable(),
                    TextInput::make('selling_amount')->label(__('Selling amount'))->numeric()->minValue(0)->prefix('৳')->required(),
                    Repeater::make('local_items')->label(__('Local BD expenses'))
                        ->schema([
                            TextInput::make('label')->label(__('Details'))->hiddenLabel()->maxLength(255),
                            TextInput::make('amount')->label(__('Amount BDT'))->hiddenLabel()->numeric()->minValue(0)->prefix('৳'),
                        ])->table([
                            \Filament\Forms\Components\Repeater\TableColumn::make(__('Details')),
                            \Filament\Forms\Components\Repeater\TableColumn::make(__('Amount BDT'))->width('12rem'),
                        ])->addActionLabel(__('Add a line'))->defaultItems(0)->reorderable(),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                    $clean = fn (?array $items): array => collect($items ?? [])
                        ->filter(fn (array $item): bool => filled($item['label'] ?? null))
                        ->map(fn (array $item): array => ['label' => trim((string) $item['label']), 'amount' => round((float) ($item['amount'] ?? 0), 2)])
                        ->values()->all();

                    ProjectProfitReport::query()->updateOrCreate(
                        ['project_id' => $this->record->getKey()],
                        [
                            'company_id' => $this->record->company_id,
                            'machine_name' => filled($data['machine_name'] ?? null) ? trim((string) $data['machine_name']) : null,
                            'purchase_items' => $clean($data['purchase_items'] ?? []),
                            'selling_amount' => round((float) ($data['selling_amount'] ?? 0), 2),
                            'local_items' => $clean($data['local_items'] ?? []),
                        ],
                    );

                    Notification::make()->success()->title(__('Profit share report saved'))->send();
                }),
            Action::make('openProfitReport')
                ->label(__('Open profit share report'))
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->visible(fn (): bool => $this->record->profitReport !== null)
                ->url(fn (): string => ImsPanelLinks::route('investments.reports.profit-share', $this->record))
                ->openUrlInNewTab(),
            Action::make('shareProfit')
                ->label(__('Share profit with investors'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false)
                    && app(ProjectProfitShareService::class)->canShare($this->record))
                ->modalHeading(__('Share the profit of :project', ['project' => $this->record->name]))
                ->modalDescription(__('Closes the project, works out every investor\'s share and confirms it in one step. Then pay the shares from the payout list.'))
                ->schema([
                    TextInput::make('net_profit')
                        ->label(__('Net profit to distribute'))
                        ->numeric()->prefix('৳')->minValue(0)->required()
                        ->default(fn () => app(ProfitShareReportService::class)->settlementInputs($this->record)['net'] ?? null)
                        ->readOnly(fn (): bool => $this->record->profitReport !== null)
                        ->infoTip(__('The profit before the split. Investors get their percentage of it, shared by capital.')),
                    DatePicker::make('settled_on')
                        ->label(__('Settlement date'))
                        ->default(now())->maxDate(now())->required()
                        ->infoTip(__('The day this settlement is recorded on. Choose the real day for an old settlement.')),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        $settlement = app(ProjectProfitShareService::class)->share($this->record, (float) $data['net_profit'], (int) auth()->id(), \Illuminate\Support\Carbon::parse($data['settled_on']));
                    } catch (\RuntimeException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title(__('Profit shared with the investors'))->send();
                    $this->redirect(ProjectSettlementResource::getUrl('view', ['record' => $settlement]));
                }),
            Action::make('register')
                ->label(__('Investor Register'))
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->url(fn (): string => ImsPanelLinks::route('investments.reports.project-register', $this->record))
                ->openUrlInNewTab(),
            Action::make('settle')
                ->label(__('Calculate & Settle'))
                ->icon('heroicon-o-calculator')
                ->color('danger')
                ->visible(fn (): bool => $this->record->status === 'closed' && ! $this->record->awaitsProfitReport() && (auth()->user()?->hasPermission('investments.settle') ?? false))
                ->requiresConfirmation()
                ->modalDescription(__('This creates a DRAFT settlement and payout schedule from the recorded direct costs. Review it, then Confirm (or Void and recalculate).'))
                ->schema([
                    Callout::make(__('The capital base is not the landed cost'))
                        ->description(fn (): string => static::capitalGapMessage($this->record))
                        ->status('warning')
                        ->visible(fn (): bool => $this->record->capitalBaseGap() !== null)
                        ->columnSpanFull(),
                    DatePicker::make('settled_on')
                        ->label(__('Settlement date'))
                        ->default(now())->maxDate(now())->required()
                        ->infoTip(__('The day this settlement is recorded on. Choose the real day for an old settlement.')),
                    Select::make('basis')
                        ->label(__('How is the amount decided?'))
                        ->options([
                            ProjectSettlement::BASIS_SALES => __('From the sales revenue'),
                            ProjectSettlement::BASIS_MANUAL => __('Profit entered by hand (no sales needed)'),
                        ])
                        ->default(ProjectSettlement::BASIS_SALES)
                        ->required()
                        ->live()
                        ->infoTip(__('Investors are paid their profit share every cycle, sales or not. Choose "Profit entered by hand" to pay the cycle without waiting for sales.')),
                    TextInput::make('total_revenue')->numeric()->prefix('৳')->minValue(0)->live(debounce: 500)
                        ->required(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL)
                        ->visible(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL)
                        // info-tip:keep (live values: direct cost and the net worked out from the revenue typed)
                        ->helperText(fn (Get $get): string => __('The actual selling amount. Direct cost: :cost → Net: :net', [
                            'cost' => MoneyFormatter::screenCurrency($this->record->totalCostItems()),
                            'net' => MoneyFormatter::screenCurrency((float) ($get('total_revenue') ?? 0) - $this->record->totalCostItems()),
                        ])),
                    TextInput::make('manual_net_profit')
                        ->label(__('Net profit to distribute'))
                        ->numeric()->prefix('৳')->minValue(0)->live(debounce: 500)
                        ->required(fn (Get $get): bool => $get('basis') === ProjectSettlement::BASIS_MANUAL)
                        ->visible(fn (Get $get): bool => $get('basis') === ProjectSettlement::BASIS_MANUAL)
                        // info-tip:keep (live value: the investor pool worked out from the profit typed)
                        ->helperText(fn (Get $get): string => __('The profit before the split. Investors get :percent% of it, shared by capital: :pool.', [
                            'percent' => rtrim(rtrim(\App\Support\BanglaDigits::numberFormat((float) $this->record->investor_share_percent, 2), '0'), '.'),
                            'pool' => MoneyFormatter::screenCurrency(round((float) ($get('manual_net_profit') ?? 0) * (float) $this->record->investor_share_percent / 100, 2)),
                        ])),
                    Select::make('outcome')
                        ->options(Lang::map(ProjectSettlement::OUTCOMES))
                        ->default('profit')
                        ->required()
                        ->live()
                        ->visible(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL)
                        ->infoTip(fn (): string => __('If net profit is negative, choose who bears the loss under clause 4 of the agreement.').' '
                            .__('Borne by investors: they bear :percent% of the loss, shared by capital and taken from their capital; the company bears the rest.', [
                                'percent' => rtrim(rtrim(\App\Support\BanglaDigits::numberFormat((float) $this->record->investor_share_percent, 2), '0'), '.'),
                            ])),
                    Textarea::make('loss_reason')
                        ->rows(2)
                        ->required(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL && $get('outcome') !== 'profit')
                        ->visible(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL && $get('outcome') !== 'profit')
                        ->infoTip(__('Why the loss happened — a short description (kept in the audit).')),
                    Checkbox::make('acknowledge_unproven_costs')
                        ->label(__('Some cost items have no purchase link or receipt — settle anyway'))
                        ->visible(fn (Get $get): bool => $get('basis') !== ProjectSettlement::BASIS_MANUAL && $this->unprovenCostLabels() !== [])
                        // info-tip:keep (live list of the cost items without proof)
                        ->helperText(fn (): string => __('Cost items without proof: :items', ['items' => implode(', ', $this->unprovenCostLabels())])),
                ])
                ->action(function (array $data): void {
                    $isManual = ($data['basis'] ?? ProjectSettlement::BASIS_SALES) === ProjectSettlement::BASIS_MANUAL;

                    $settlement = app(SettlementService::class)->calculateAndSettle(
                        $this->record,
                        (float) ($data['total_revenue'] ?? 0),
                        (int) auth()->id(),
                        (bool) ($data['acknowledge_unproven_costs'] ?? false),
                        (string) ($data['outcome'] ?? 'profit'),
                        $data['loss_reason'] ?? null,
                        $isManual ? (float) ($data['manual_net_profit'] ?? 0) : null,
                        \Illuminate\Support\Carbon::parse($data['settled_on'] ?? now()),
                    );
                    Notification::make()->success()->title(__('Draft settlement created'))->body('Net profit: '.MoneyFormatter::screenCurrency((float) $settlement->net_profit).' — review and confirm.')->send();
                    $this->redirect(ProjectSettlementResource::getUrl('view', ['record' => $settlement]));
                }),
        ];
    }
}
