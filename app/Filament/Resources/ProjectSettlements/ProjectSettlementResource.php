<?php

namespace App\Filament\Resources\ProjectSettlements;

use App\Filament\Clusters\Investments;
use App\Filament\Resources\InvestmentProjects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\ProjectSettlements\Pages\ListProjectSettlements;
use App\Filament\Resources\ProjectSettlements\Pages\ViewProjectSettlement;
use App\Filament\Resources\ProjectSettlements\Schemas\ProjectSettlementInfolist;
use App\Filament\Resources\ProjectSettlements\RelationManagers\ChannelPartnerPayoutsRelationManager;
use App\Filament\Resources\ProjectSettlements\RelationManagers\PayoutsRelationManager;
use App\Models\ProjectSettlement;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

class ProjectSettlementResource extends Resource
{
    protected static ?string $model = ProjectSettlement::class;

    protected static ?string $cluster = Investments::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('Project Settlements');
    }

    public static function getModelLabel(): string
    {
        return __('project settlement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('project settlements');
    }

    public static function getRecordTitle(?Model $record): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return $record instanceof ProjectSettlement
            ? __('Settlement #:id', ['id' => $record->getKey()])
            : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProjectSettlementInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['project', 'settledBy']))
            ->defaultSort('settled_at', 'desc')
            ->columns([
                TextColumn::make('project.name')
                    ->label(__('Project'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (ProjectSettlement $record): string => $record->project?->project_code ?: '—'),

                TextColumn::make('net_profit')
                    ->label(__('Net profit'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->color(fn (ProjectSettlement $record): string => (float) $record->net_profit < 0 ? 'danger' : 'success')
                    ->description(fn (ProjectSettlement $record): string => $record->isManualBasis() ? __('Profit entered by hand') : __('From sales revenue')),

                TextColumn::make('investor_pool_amount')
                    ->label(__('Investor pool'))
                    ->moneyWithoutTrailingZeroes('BDT'),

                TextColumn::make('company_net_amount')
                    ->label(__('Company net'))
                    ->moneyWithoutTrailingZeroes('BDT'),

                TextColumn::make('outcome')
                    ->label(__('Outcome'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(ProjectSettlement::OUTCOMES)[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'profit' ? 'success' : 'danger')
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(ProjectSettlement::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'warning',
                        'confirmed' => 'success',
                        'paid_out' => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('settled_at')
                    ->label(__('Settled'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.project-settlements.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->recordActions([ViewAction::make()->button()->color('primary')])
            ->toolbarActions([
                \Filament\Actions\BulkAction::make('confirmChecked')
                    ->label(__('Confirm checked settlements'))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (): bool => auth()->user()?->hasPermission('investments.settle') ?? false)
                    ->requiresConfirmation()
                    ->modalDescription(__('This locks the figures of every checked pending settlement. Payouts can then be marked paid. Before anyone is paid, a Super Admin can still redo an account.'))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (\Illuminate\Support\Collection $records): void {
                        abort_unless(auth()->user()?->hasPermission('investments.settle') ?? false, 403);

                        $result = app(\App\Services\Investment\GroupPendingSettlementService::class)->confirmMany($records->sortBy('settled_at'), (int) auth()->id());

                        \Filament\Notifications\Notification::make()->success()
                            ->title(__(':count settlements confirmed', ['count' => $result['confirmed']]))
                            ->body($result['skipped'] > 0 ? __(':count were not pending and were left as they are.', ['count' => $result['skipped']]) : null)
                            ->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [PayoutsRelationManager::class, ChannelPartnerPayoutsRelationManager::class, DocumentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListProjectSettlements::route('/'), 'view' => ViewProjectSettlement::route('/{record}')];
    }
}
