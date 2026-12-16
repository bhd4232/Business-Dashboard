<?php

namespace App\Filament\Resources\ProjectSettlements\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\InvestmentProjects\ProfitReportForm;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Models\ProjectSettlement;
use App\Services\Investment\ProjectProfitShareService;
use App\Services\Investment\SettlementService;
use App\Support\ImsPanelLinks;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\DB;

class ViewProjectSettlement extends ViewRecord
{
    protected static string $resource = ProjectSettlementResource::class;

    protected function getHeaderActions(): array
    {
        $canSettle = fn (): bool => auth()->user()?->hasPermission('investments.settle') ?? false;

        return [
            Action::make('register')
                ->label(__('Investor Register'))
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->url(fn (): string => ImsPanelLinks::route('investments.reports.project-register', $this->record->project_id))
                ->openUrlInNewTab(),

            Action::make('confirm')
                ->label(__('Confirm Settlement'))
                ->button()
                ->extraAttributes(['data-header-pinned' => true])
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === 'draft' && $canSettle())
                ->modalHeading(__('Confirm the settlement of :project', ['project' => (string) $this->record->project?->name]))
                ->modalDescription(__('Check and correct the figures of the profit share report. Profit and every investor\'s share are worked out for you. Confirming saves the report, works the settlement out again from it and locks the figures. Payouts can then be marked paid; only a void (before any payout is paid) can undo it.'))
                ->modalWidth('3xl')
                ->modalSubmitActionLabel(__('Confirm Settlement'))
                ->fillForm(fn (): array => ProfitReportForm::fill($this->record->project))
                ->schema(fn (): array => ProfitReportForm::components($this->record->project))
                ->action(function (array $data, Action $action): void {
                    abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                    try {
                        $settlement = DB::transaction(function () use ($data): ProjectSettlement {
                            ProfitReportForm::save($this->record->project, $data);

                            return app(ProjectProfitShareService::class)->confirmDraftFromReport($this->record, (int) auth()->id());
                        });
                    } catch (\RuntimeException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title(__('Settlement confirmed'))->send();
                    $this->redirect(ProjectSettlementResource::getUrl('view', ['record' => $settlement]));
                }),

            Action::make('void')
                ->label(__('Void Settlement'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->status !== 'paid_out' && ! $this->record->hasPaidPayouts() && (auth()->user()?->hasPermission('ims.settlement.void') ?? false))
                ->schema([
                    // IMS v2 (PRD FR-48): Super Admin only, a reason of 10 letters or more.
                    Textarea::make('reason')->label(__('Void reason'))->rows(2)->required()->minLength(10),
                ])
                ->requiresConfirmation()
                ->modalDescription(__('This deletes the settlement and its payout schedule and re-opens the project as "closed" so it can be settled again. Only possible while no payout has been paid.'))
                ->action(function (array $data): void {
                    $projectId = $this->record->project_id;
                    app(SettlementService::class)->voidSettlement($this->record, (string) $data['reason'], (int) auth()->id());
                    Notification::make()->success()->title(__('Settlement voided'))->body(__('The project is re-openable for a fresh settlement.'))->send();
                    $this->redirect(InvestmentProjectResource::getUrl('view', ['record' => $projectId]));
                }),
        ];
    }
}
