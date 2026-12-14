<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\InvestmentProjects\ProfitReportForm;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Models\InvestmentProject;
use App\Models\ProjectSettlement;
use App\Services\Investment\ProfitShareReportService;
use App\Services\Investment\ProjectProfitShareService;
use App\Services\Investment\SettlementService;
use App\Support\ImsPanelLinks;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Callout;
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
                ->fillForm(fn (): array => ProfitReportForm::fill($this->record))
                ->schema(fn (): array => ProfitReportForm::components($this->record))
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                    ProfitReportForm::save($this->record, $data);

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
                ->modalDescription(__('Check and correct the figures of the profit share report. Profit and every investor\'s share are worked out for you. Confirming closes the project, saves the report and confirms the settlement in one step. Then pay the shares from the payout list.'))
                ->modalWidth('3xl')
                ->modalSubmitActionLabel(__('Confirm and share'))
                ->fillForm(fn (): array => ProfitReportForm::fill($this->record) + ['settled_on' => now()->toDateString()])
                ->schema(fn (): array => [
                    ...ProfitReportForm::components($this->record),
                    DatePicker::make('settled_on')
                        ->label(__('Settlement date'))
                        ->maxDate(now())->required()
                        ->infoTip(__('The day this settlement is recorded on. Choose the real day for an old settlement.')),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);
                        $settlement = \Illuminate\Support\Facades\DB::transaction(function () use ($data): ProjectSettlement {
                            ProfitReportForm::save($this->record, $data);
                            $net = (float) (app(ProfitShareReportService::class)->settlementInputs($this->record->refresh())['net'] ?? 0);

                            return app(ProjectProfitShareService::class)->share($this->record, $net, (int) auth()->id(), \Illuminate\Support\Carbon::parse($data['settled_on']));
                        });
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
