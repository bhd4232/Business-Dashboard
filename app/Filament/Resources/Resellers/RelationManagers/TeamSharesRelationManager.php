<?php

namespace App\Filament\Resources\Resellers\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Resellers\Actions\TeamLeaderActions;
use App\Models\Customer;
use App\Models\ResellerTeamCommission;
use App\Services\ResellerTeamService;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A leader's shares, order by order. The rows follow the orders; the only thing staff decide here is a share that is on
 * hold because the leader is blocked, each time with a reason (owner rule 2026-12-18).
 */
class TeamSharesRelationManager extends RelationManager
{
    protected static string $relationship = 'teamCommissions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Team share');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Customer
            && $ownerRecord->hasLeaderRate()
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Team share'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['order', 'member']))
            ->columns([
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->url(fn (ResellerTeamCommission $record): ?string => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null),
                TextColumn::make('member.name')->label(__('Team member'))->placeholder(__('Deleted'))->searchable(),
                TextColumn::make('company_amount')->label(__('Company gets'))->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state))->toggleable(),
                TextColumn::make('amount')->label(__('Leader\'s share'))->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state))->sortable(),
                TextColumn::make('held_amount')->label(__('On hold'))->formatStateUsing(fn ($state): string => MoneyFormatter::screenCurrency((float) $state))->sortable(),
                TextColumn::make('state')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (ResellerTeamCommission $record): string => $record->stateLabel())
                    ->color(fn (ResellerTeamCommission $record): string => ResellerTeamCommission::stateColor($record->state())),
                TextColumn::make('created_at')->label(__('Created'))->dateTime()->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.resellers.relation-team-share-card')
                    ->hiddenFrom('md')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-reseller-rel-card-cell']),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label(__('Status'))
                    ->options(fn (): array => Lang::map(ResellerTeamCommission::STATES))
                    ->query(fn (Builder $query, array $data): Builder => $query->inState($data['value'] ?? null)),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ActionGroup::make([
                    $this->decision(Action::make('releaseHeld'), true)
                        ->action(fn (ResellerTeamCommission $record, array $data) => $this->decide([(int) $record->getKey()], true, $data['reason'])),
                    $this->decision(Action::make('refuseHeld'), false)
                        ->action(fn (ResellerTeamCommission $record, array $data) => $this->decide([(int) $record->getKey()], false, $data['reason'])),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (ResellerTeamCommission $record): bool => $this->canDecide() && (float) $record->held_amount > 0),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    $this->decision(BulkAction::make('releaseSelected'), true)
                        ->action(fn (Collection $records, array $data) => $this->decide($records->modelKeys(), true, $data['reason']))
                        ->deselectRecordsAfterCompletion(),
                    $this->decision(BulkAction::make('refuseSelected'), false)
                        ->action(fn (Collection $records, array $data) => $this->decide($records->modelKeys(), false, $data['reason']))
                        ->deselectRecordsAfterCompletion(),
                ])->visible(fn (): bool => $this->canDecide()),
            ])
            ->emptyStateHeading(__('No team share yet'));
    }

    /**
     * @template T of Action
     *
     * @param  T  $action
     * @return T
     */
    protected function decision(Action $action, bool $release): Action
    {
        return $action
            ->label($release ? __('Give it to the leader') : __('Do not pay it'))
            ->icon($release ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
            ->color($release ? 'success' : 'danger')
            ->requiresConfirmation()
            ->modalDescription($release
                ? __('The share on hold becomes the leader\'s, although they stay blocked. They can withdraw it once the order is delivered. This cannot be undone.')
                : __('The share on hold is not paid to the leader. The team member\'s price does not change. This cannot be undone.'))
            ->schema([TeamLeaderActions::reason(__('Kept in the audit log.'))]);
    }

    /** @param  list<int>  $rowIds */
    protected function decide(array $rowIds, bool $release, string $reason): void
    {
        abort_unless($this->canDecide(), 403);

        $count = app(ResellerTeamService::class)->decideHeld($this->getOwnerRecord(), $rowIds, $release, $reason);

        $notification = $count > 0
            ? Notification::make()->success()->title($release ? __(':count shares were given to the leader.', ['count' => $count]) : __(':count shares will not be paid.', ['count' => $count]))
            : Notification::make()->warning()->title(__('None of the chosen rows is on hold.'));
        $notification->send();
    }

    protected function canDecide(): bool
    {
        return $this->getOwnerRecord()->isBlockedLeader() && TeamLeaderActions::allowed();
    }
}
