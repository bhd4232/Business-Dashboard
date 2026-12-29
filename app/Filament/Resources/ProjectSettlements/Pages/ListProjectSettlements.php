<?php

namespace App\Filament\Resources\ProjectSettlements\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Services\Investment\GroupPendingSettlementService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListProjectSettlements extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ProjectSettlementResource::class;

    protected function getHeaderActions(): array
    {
        $service = fn (): GroupPendingSettlementService => app(GroupPendingSettlementService::class);

        return [
            Action::make('settleFinished')
                ->label(__('Settle finished projects'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->hasPermission('investments.settle') ?? false) && $service()->candidates()->isNotEmpty())
                ->modalHeading(__('Settle finished projects'))
                ->modalDescription(__('Every project whose period is over and that is not settled yet is listed. Type the net profit of each one you want to settle now (blank = later). Each is settled on the day its period ended.'))
                ->schema(fn (): array => $service()->candidates()->map(
                    fn ($project) => TextInput::make('profit_'.$project->id)
                        ->label(($project->group?->group_code ? $project->group->group_code.' · P'.$project->sequence_in_group : $project->name).' · '.\App\Support\LocalTime::date($project->start_date).' → '.\App\Support\LocalTime::date($project->end_date))
                        ->numeric()->minValue(0)->prefix('৳')
                        ->default(fn () => app(\App\Services\Investment\ProfitShareReportService::class)->settlementInputs($project)['net'] ?? null)
                        ->readOnly(fn (): bool => $project->profitReport !== null)
                        ->infoTip($project->profitReport ? __('This project has a profit share report. It is settled from the report, so this figure cannot be changed here.') : null)
                )->push(Toggle::make('confirm_now')->label(__('Confirm them at once'))->default(true)
                    ->infoTip(__('On: the settlements are confirmed straight away, ready for payout. Off: they wait as pending drafts for you to check.')))->all())
                ->action(function (array $data, Action $action) use ($service): void {
                    abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                    $confirm = (bool) ($data['confirm_now'] ?? false);
                    $profits = collect($data)->except('confirm_now')->mapWithKeys(fn ($value, string $key): array => [(int) substr($key, 7) => $value])->all();

                    try {
                        $made = $service()->prepare(null, $profits, (int) auth()->id(), confirm: $confirm);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()
                        ->title($confirm ? __(':count settlements confirmed', ['count' => $made->count()]) : __(':count pending settlements prepared', ['count' => $made->count()]))
                        ->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
