<?php

namespace App\Filament\Resources\ProjectSettlements\Pages;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Services\Investment\SettlementService;
use App\Support\ImsPanelLinks;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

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
                ->label(__('Finalise the account'))
                ->button()
                ->extraAttributes(['data-header-pinned' => true])
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === 'draft' && $canSettle())
                ->requiresConfirmation()
                ->modalDescription(__('Once finalised, the figures cannot be changed. Investors can then be paid, and they are told. If it was a mistake, a Super Admin can delete this account and make it again, as long as nobody has been paid yet.'))
                ->action(function (): void {
                    app(SettlementService::class)->confirmSettlement($this->record, (int) auth()->id());
                    Notification::make()->success()->title(__('Settlement confirmed'))->send();
                    $this->redirect(ProjectSettlementResource::getUrl('view', ['record' => $this->record]));
                }),

            ActionGroup::make([Action::make('void')
                ->label(__('Redo this account'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->visible(fn (): bool => $this->record->status !== 'paid_out' && ! $this->record->hasPaidPayouts() && (auth()->user()?->hasPermission('ims.settlement.void') ?? false))
                ->schema([
                    // IMS v2 (PRD FR-48): Super Admin only, a reason of 10 letters or more.
                    Textarea::make('reason')->label(__('Why are you redoing it?'))->rows(2)->required()->minLength(10),
                ])
                ->requiresConfirmation()
                ->modalDescription(__('The figures of this account are set aside and the project goes back to waiting for its account, so it can be made again. You can bring the earlier account back from the project page. Not possible once anyone has been paid. Write why you are redoing it.'))
                ->action(function (array $data): void {
                    $projectId = $this->record->project_id;
                    app(SettlementService::class)->voidSettlement($this->record, (string) $data['reason'], (int) auth()->id());
                    Notification::make()->success()->title(__('Ready to redo'))->body(__('The project is ready for a new account. You can also bring the earlier one back from the project page.'))->send();
                    $this->redirect(InvestmentProjectResource::getUrl('view', ['record' => $projectId]));
                })])
                ->label(__('More'))
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->iconButton(),
        ];
    }
}
