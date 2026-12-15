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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\HtmlString;
use Filament\Schemas\Components\Utilities\Get;
use App\Support\Lang;

class ViewInvestmentProject extends ViewRecord
{
    protected static string $resource = InvestmentProjectResource::class;

    /** @return list<string> */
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

    /** Live figures under the account form: gross after step 1, net and every investor's profit after step 2. */
    protected function accountPreview(Get $get, bool $withNet): HtmlString
    {
        $report = new ProjectProfitReport([
            'purchase_items' => app(ProjectProfitShareService::class)->cleanItems((array) $get('purchase_items')),
            'selling_amount' => (float) ($get('selling_amount') ?: 0),
            'local_items' => $withNet ? app(ProjectProfitShareService::class)->cleanItems((array) $get('local_items')) : [],
        ]);
        $service = app(ProfitShareReportService::class);
        $figures = $service->figures($this->record, $report);
        $money = fn (float $value): string => '৳'.MoneyFormatter::screenNumber($value);
        $rows = [
            [__('Cost up to arrival in Bangladesh'), $money((float) $figures['purchase_total'])],
            [__('Selling amount'), $money((float) $figures['selling'])],
            [__('Gross profit'), $money((float) $figures['gross'])],
        ];

        if ($withNet) {
            $rows[] = [__('Expenses in Bangladesh'), $money((float) $figures['local_total'])];
            $rows[] = [__('Net profit'), $money((float) $figures['net'])];
            $rows[] = [__('Investors\' share (:percent%)', ['percent' => rtrim(rtrim((string) $figures['investor_percent'], '0'), '.')]), $money((float) $figures['pool'])];
            $rows[] = [__('Profit per lakh'), $money((float) $figures['rate_per_lac'])];

            foreach ($service->lines($this->record, (int) $figures['rate_per_lac']) as $line) {
                $rows[] = ['— '.$line['name'], $money((float) $line['profit'])];
            }
        }

        return new HtmlString('<table class="w-full text-sm">'.collect($rows)->map(fn (array $row): string => '<tr><td class="py-1 pe-6">'.e($row[0]).'</td><td class="py-1 text-end font-medium whitespace-nowrap">'.e($row[1]).'</td></tr>')->implode('').'</table>');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('restoreSettlement')
                ->label(__('Bring the earlier account back'))
                ->icon('heroicon-o-arrow-uturn-right')
                ->color('warning')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false)
                    && app(\App\Services\Investment\SettlementService::class)->lastVoided($this->record) !== null)
                ->requiresConfirmation()
                ->modalDescription(__('The earlier account is made again with the same profit and date, and finalised again if it had been finalised. Choices on payouts (such as keeping profit in the group) must be made again.'))
                ->action(function (): void {
                    try {
                        app(\App\Services\Investment\SettlementService::class)->restoreVoided($this->record, (int) auth()->id());
                    } catch (\RuntimeException $exception) {
                        Notification::make()->danger()->title(__('Could not bring it back'))->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('The account is back'))->send();
                    $this->redirect(InvestmentProjectResource::getUrl('view', ['record' => $this->record]));
                }),
            Action::make('calculateAccount')
                ->label(fn (): string => $this->record->settlement()->exists() ? __('Change the account') : __('Make the account'))
                ->icon('heroicon-o-calculator')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false)
                    && app(ProjectProfitShareService::class)->canCalculate($this->record))
                ->modalHeading(__('Account of :project', ['project' => $this->record->name]))
                ->modalWidth('3xl')
                ->fillForm(fn (): array => [
                    'machine_name' => $this->record->profitReport?->machine_name,
                    'purchase_items' => $this->record->profitReport?->purchase_items ?: [['label' => '', 'amount' => null]],
                    'selling_amount' => $this->record->profitReport?->selling_amount,
                    'local_items' => $this->record->profitReport?->local_items ?: [],
                    'settled_on' => ($this->record->settlement?->settled_at ?? $this->record->end_date ?? now())->toDateString(),
                ])
                ->steps([
                    Step::make('gross')
                        ->label(__('Gross profit (up to arrival in Bangladesh)'))
                        ->schema([
                            TextInput::make('machine_name')->label(__('Machine / goods name'))->maxLength(255),
                            Repeater::make('purchase_items')->label(__('Cost up to arrival in Bangladesh'))
                                ->schema([
                                    TextInput::make('label')->label(__('Details'))->hiddenLabel()->maxLength(255),
                                    TextInput::make('amount')->label(__('Amount BDT'))->hiddenLabel()->numeric()->minValue(0)->prefix('৳')->live(onBlur: true),
                                ])->table([
                                    \Filament\Forms\Components\Repeater\TableColumn::make(__('Details')),
                                    \Filament\Forms\Components\Repeater\TableColumn::make(__('Amount BDT'))->width('12rem'),
                                ])->addActionLabel(__('Add a line'))->defaultItems(1)->reorderable()->live(onBlur: true),
                            TextInput::make('selling_amount')->label(__('Selling amount'))->numeric()->minValue(0)->prefix('৳')->required()->live(onBlur: true),
                            Text::make(fn (Get $get): HtmlString => $this->accountPreview($get, false)),
                        ]),
                    Step::make('net')
                        ->label(__('Net profit (after the expenses in Bangladesh)'))
                        ->schema([
                            Repeater::make('local_items')->label(__('Expenses in Bangladesh (local expenses, loading, unloading …)'))
                                ->schema([
                                    TextInput::make('label')->label(__('Details'))->hiddenLabel()->maxLength(255),
                                    TextInput::make('amount')->label(__('Amount BDT'))->hiddenLabel()->numeric()->minValue(0)->prefix('৳')->live(onBlur: true),
                                ])->table([
                                    \Filament\Forms\Components\Repeater\TableColumn::make(__('Details')),
                                    \Filament\Forms\Components\Repeater\TableColumn::make(__('Amount BDT'))->width('12rem'),
                                ])->addActionLabel(__('Add a line'))->defaultItems(0)->reorderable()->live(onBlur: true),
                            DatePicker::make('settled_on')
                                ->label(__('Account date'))
                                ->maxDate(now())->required()
                                ->infoTip(__('The day this account is recorded on. Choose the real day for an old one.')),
                            Text::make(fn (Get $get): HtmlString => $this->accountPreview($get, true)),
                        ]),
                ])
                ->modalSubmitActionLabel(__('Save the account'))
                ->action(function (array $data, Action $action): void {
                    abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                    try {
                        $settlement = app(ProjectProfitShareService::class)->calculate($this->record, $data, \Illuminate\Support\Carbon::parse($data['settled_on']), (int) auth()->id());
                    } catch (\RuntimeException|\Illuminate\Validation\ValidationException $exception) {
                        Notification::make()->danger()->title($exception instanceof \Illuminate\Validation\ValidationException ? collect($exception->errors())->flatten()->first() : $exception->getMessage())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()
                        ->title($settlement->status === 'confirmed' ? __('The account is saved and the investors can see it') : __('The account is saved. Check it, then show it to the investors.'))
                        ->send();
                    $this->redirect(InvestmentProjectResource::getUrl('view', ['record' => $this->record]));
                }),
            Action::make('publishAccount')
                ->label(__('Show to the investors'))
                ->icon('heroicon-o-eye')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false) && $this->record->settlement?->status === 'draft')
                ->requiresConfirmation()
                ->modalDescription(__('Each investor will see their profit in their portal and is told. Then you can pay them. Until someone is paid, you can still change the account.'))
                ->action(function (): void {
                    app(SettlementService::class)->confirmSettlement($this->record->settlement, (int) auth()->id());
                    Notification::make()->success()->title(__('The investors can see their profit now'))->send();
                    $this->redirect(InvestmentProjectResource::getUrl('view', ['record' => $this->record]));
                }),
            EditAction::make()
                ->button()
                ->color('primary')
                ->extraAttributes(['data-header-pinned' => true]),
            Action::make('profitReport')
                ->hidden()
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
                ->hidden()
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
        ];
    }
}
