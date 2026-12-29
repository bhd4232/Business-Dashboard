<?php

namespace App\Filament\Resources\Resellers\Tables;

use App\Filament\Resources\Resellers\Actions\ResellerPasswordActions;
use App\Filament\Resources\Resellers\Actions\ResellerPortalOpenAction;
use App\Models\Customer;
use App\Models\ResellerLevel;
use App\Services\ResellerTeamService;
use App\Support\BanglaDigits;
use App\Support\Lang;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class ResellersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('resellerLevel')
                ->withSum('depositEntries as deposit_balance', 'amount')
                ->withCount('resellerOrders')
                ->when(ResellerTeamService::usedHere(), fn (Builder $query): Builder => $query->with('referrer')->withCount('teamMembers')))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Reseller'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Customer $record): string => $record->business_name ?: __('Applicant')),

                TextColumn::make('reseller_status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): ?string => Lang::map(Customer::RESELLER_STATUSES)[$state] ?? $state)
                    ->color(fn (?string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->sortable()
                    ->description(fn (Customer $record): string => $record->created_at ? LocalTime::date($record->created_at) : '—'),

                TextColumn::make('phone')
                    ->label(__('Contact'))
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn (Customer $record): string => $record->email ?: __('Applicant')),

                TextColumn::make('reseller_slug')
                    ->label(__('Store'))
                    ->placeholder(__('Not approved yet'))
                    ->formatStateUsing(fn (?string $state, Customer $record): ?string => $record->resellerStoreUrl() ?: $state)
                    ->copyable()
                    ->description(fn (Customer $record): string => $record->resellerLevel?->name ?: __('No level')),

                TextColumn::make('deposit_balance')
                    ->label(__('Deposit'))
                    ->state(fn (Customer $record): float => (float) $record->deposit_balance)
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (Customer $record): string => BanglaDigits::localize(trans_choice(':count order|:count orders', (int) $record->reseller_orders_count, ['count' => (int) $record->reseller_orders_count]))),

                // Only on a wide screen, so the buttons stay in view on a laptop; the Team filter and the page itself work everywhere.
                TextColumn::make('referrer.name')
                    ->label(__('In the team of'))
                    ->placeholder(__('Nobody'))
                    ->visible(fn (): bool => ResellerTeamService::usedHere())
                    ->visibleFrom('2xl')
                    ->toggleable(),

                TextColumn::make('team_members_count')
                    ->label(__('Team size'))
                    ->state(fn (Customer $record): ?int => $record->hasLeaderRate() ? (int) $record->team_members_count : null)
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number((int) $state))
                    ->placeholder('-')
                    ->description(fn (Customer $record): ?string => $record->isBlockedLeader() ? __('Blocked leader') : null)
                    ->sortable()
                    ->visible(fn (): bool => ResellerTeamService::usedHere())
                    ->visibleFrom('2xl')
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.resellers.list-card')
                    ->hiddenFrom('md')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-reseller-card-cell']),
            ])
            ->filters([
                SelectFilter::make('reseller_status')
                    ->label(__('Status'))
                    ->options(fn (): array => collect(Customer::RESELLER_STATUSES)->except('none')->all()),
                SelectFilter::make('reseller_level_id')
                    ->label(__('Level'))
                    ->options(fn (): array => ResellerLevel::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('team')
                    ->label(__('Team'))
                    ->options(fn (): array => [
                        'leaders' => __('Team leaders'),
                        'blocked' => __('Blocked leaders'),
                        'members' => __('Team members'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'leaders' => $query->where('team_leader_status', Customer::LEADER_APPROVED),
                        'blocked' => $query->where('team_leader_status', Customer::LEADER_BLOCKED),
                        'members' => $query->whereNotNull('referred_by_customer_id'),
                        default => $query,
                    })
                    ->visible(fn (): bool => ResellerTeamService::usedHere()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->color('primary')
                    ->visible(fn (Customer $record): bool => $record->reseller_status === 'pending' && self::mayDecide())
                    ->action(function (Customer $record): void {
                        $record->ensureResellerSlug();
                        $record->reseller_status = 'approved';
                        $record->save();
                    }),

                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->color('danger')
                    ->tooltip(__('Reject'))
                    ->visible(fn (Customer $record): bool => $record->reseller_status !== 'rejected' && self::mayDecide())
                    ->requiresConfirmation()
                    ->schema([
                        Textarea::make('reseller_rejection_reason')
                            ->label(__('Reason'))
                            ->infoTip(__('The applicant reads this after signing in to the portal. Leave it empty to show no reason.'))
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(fn (Customer $record, array $data) => $record->update([
                        'reseller_status' => 'rejected',
                        'reseller_rejection_reason' => filled($data['reseller_rejection_reason'] ?? null) ? trim($data['reseller_rejection_reason']) : null,
                    ])),

                ViewAction::make()
                    ->label(__('Open action'))
                    ->button()
                    ->color('primary')
                    ->visible(fn (Customer $record): bool => $record->reseller_status !== 'pending'),

                ActionGroup::make([
                    EditAction::make(),
                    ResellerPortalOpenAction::make(),
                    ResellerPasswordActions::setPassword(),
                    ResellerPasswordActions::emailResetLink(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approveSelected')
                        ->label(__('Approve selected'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->visible(fn (): bool => self::mayDecide())
                        ->action(function (Collection $records): void {
                            $records->each(function (Customer $record): void {
                                $record->ensureResellerSlug();
                                $record->reseller_status = 'approved';
                                $record->save();
                            });

                            Notification::make()->title(__('Resellers approved'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('setLevel')
                        ->label(__('Set level'))
                        ->icon(Heroicon::OutlinedTrophy)
                        ->visible(fn (): bool => self::mayDecide())
                        ->schema([
                            Select::make('reseller_level_id')
                                ->label(__('Reseller level'))
                                ->options(fn (): array => ResellerLevel::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                                ->placeholder(__('No level'))
                                ->native(false),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $levelId = filled($data['reseller_level_id'] ?? null) ? (int) $data['reseller_level_id'] : null;
                            $level = $levelId ? ResellerLevel::query()->find($levelId) : null;

                            // A level is only ever given to resellers of its own company.
                            $own = $records->filter(fn (Customer $record): bool => $level === null || (int) $record->company_id === (int) $level->company_id);
                            $own->each(fn (Customer $record) => $record->update(['reseller_level_id' => $level?->getKey()]));

                            Notification::make()
                                ->title(__(':count resellers updated.', ['count' => $own->count()]))
                                ->body($own->count() < $records->count() ? __(':count resellers were left as they are: they belong to another company.', ['count' => $records->count() - $own->count()]) : null)
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('rejectSelected')
                        ->label(__('Reject selected'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (): bool => self::mayDecide())
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            // No reason is asked here, so an older one is not shown to them again.
                            $records->each->update(['reseller_status' => 'rejected', 'reseller_rejection_reason' => null]);

                            Notification::make()->title(__('Resellers rejected'))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Approving, rejecting and giving a level change a reseller: staff who may only look at customers cannot (as in the staff app). */
    private static function mayDecide(): bool
    {
        return Auth::user()?->canPerformModelAbility('update', Customer::class) ?? false;
    }
}
