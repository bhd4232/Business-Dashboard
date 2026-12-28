<?php

namespace App\Filament\Resources\InvestorGroups\RelationManagers;

use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Services\Investment\GroupPendingSettlementService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use App\Support\Lang;

/** The projects a group has run (Project 1, 2, 3 …). Read only: the cycle creates them. */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    public static function getTitle($ownerRecord, string $pageClass): string
    {
        return __('Projects');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withSum('investments', 'amount'))
            ->defaultSort('sequence_in_group')
            ->paginated(false)
            ->columns([
                TextColumn::make('sequence_in_group')->label(__('Project no.'))->formatStateUsing(fn ($state): string => 'P'.$state),
                TextColumn::make('project_code')->label(__('Project Code'))
                    ->url(fn (InvestmentProject $record): string => InvestmentProjectResource::getUrl('view', ['record' => $record])),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(InvestmentProject::STATUSES)[$state] ?? $state)),
                TextColumn::make('start_date')->label(__('Start date'))->date(),
                TextColumn::make('end_date')->label(__('End date'))->date()->placeholder('-'),
                TextColumn::make('settlement.status')->label(__('Settlement'))->badge()->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => $state === 'draft' ? __('Pending check') : __(\App\Models\ProjectSettlement::STATUSES[$state] ?? (string) $state))
                    ->color(fn (?string $state): string => $state === 'draft' ? 'warning' : 'success'),
                TextColumn::make('investments_sum_amount')->label(__('Invested'))->moneyWithoutTrailingZeroes('BDT'),
                ViewColumn::make('phone_card')
                    ->view('filament.investor-groups.relation-project-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->extraAttributes(['class' => 'zz-project-relation'])
            ->headerActions([$this->prepareSettlementsAction()])
            ->recordActions([
                ViewAction::make()->url(fn (InvestmentProject $record): string => InvestmentProjectResource::getUrl('view', ['record' => $record])),
            ]);
    }

    /** Old cycles with no settlement: staff enter each cycle's profit and get pending (draft) settlements to check. */
    private function prepareSettlementsAction(): Action
    {
        $group = fn (): InvestorGroup => $this->getOwnerRecord();
        $service = fn (): GroupPendingSettlementService => app(GroupPendingSettlementService::class);

        return Action::make('prepareSettlements')
            ->label(__('Prepare pending settlements'))
            ->icon('heroicon-o-clipboard-document-check')
            ->color('warning')
            ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false) && $service()->candidates($group())->isNotEmpty())
            ->modalHeading(__('Prepare pending settlements'))
            ->modalDescription(__('Enter the net profit of each finished cycle. Each one becomes a pending (draft) settlement dated on the day its cycle ended. Nothing is paid until you check and confirm it. Leave a project blank to do it later.'))
            ->schema(fn (): array => $service()->candidates($group())->map(
                fn ($project) => TextInput::make('profit_'.$project->id)
                    ->label('P'.$project->sequence_in_group.' · '.\App\Support\LocalTime::date($project->start_date).' → '.\App\Support\LocalTime::date($project->end_date))
                    ->numeric()->minValue(0)->prefix('৳')
                    ->default(fn () => app(\App\Services\Investment\ProfitShareReportService::class)->settlementInputs($project)['net'] ?? null)
                    ->readOnly(fn (): bool => $project->profitReport !== null)
                    ->infoTip($project->profitReport ? __('This project has a profit share report. It is settled from the report, so this figure cannot be changed here.') : null)
            )->push(\Filament\Forms\Components\Toggle::make('confirm_now')->label(__('Confirm them at once'))
                ->infoTip(__('On: the settlements are confirmed straight away, ready for payout. Off: they wait as pending drafts for you to check.')))->all())
            ->action(function (array $data, Action $action) use ($group, $service): void {
                abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                $confirm = (bool) ($data['confirm_now'] ?? false);
                $profits = collect($data)->except('confirm_now')->mapWithKeys(fn ($value, string $key): array => [(int) substr($key, 7) => $value])->all();

                try {
                    $made = $service()->prepare($group(), $profits, (int) auth()->id(), confirm: $confirm);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()
                    ->title($confirm ? __(':count settlements confirmed', ['count' => $made->count()]) : __(':count pending settlements prepared', ['count' => $made->count()]))
                    ->body($confirm ? null : __('Open each one from Project Settlements, check it, then press Confirm Settlement.'))
                    ->send();
            });
    }
}
