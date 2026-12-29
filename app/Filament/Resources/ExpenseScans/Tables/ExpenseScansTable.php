<?php

namespace App\Filament\Resources\ExpenseScans\Tables;

use App\Models\ExpenseScan;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class ExpenseScansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('user')
                ->withCount('items')
                ->withSum('items', 'amount'))
            ->headerActions([])
            ->columns([
                TextColumn::make('id')
                    ->label(__('Scan #'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (ExpenseScan $record): string => __('Uploaded by').' '.($record->user?->name ?: '—')),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(ExpenseScan::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state): string => ExpenseScan::statusColor($state)),

                TextColumn::make('items_count')
                    ->label(__('Lines'))
                    ->description(fn (ExpenseScan $record): string => __(':count line(s)', ['count' => $record->items_count])),

                TextColumn::make('items_sum_amount')
                    ->label(__('Total'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->placeholder('—')
                    ->description(fn (ExpenseScan $record): string => $record->published_at
                        ? __('Published').' '.\App\Support\LocalTime::date($record->published_at)
                        : __('Not published')),

                TextColumn::make('created_at')
                    ->label(__('Uploaded'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.expense-scans.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(Lang::map(ExpenseScan::STATUSES)),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__('Open action'))
                    ->button()
                    ->color('primary')
                    ->visible(fn (ExpenseScan $record): bool => $record->isPublished() || $record->isBusy()),

                EditAction::make()
                    ->label(__('Review'))
                    ->button()
                    ->color('primary')
                    ->visible(fn (ExpenseScan $record): bool => ! $record->isPublished() && ! $record->isBusy()),

                ActionGroup::make([
                    ViewAction::make('open')
                        ->label(__('Open action'))
                        ->visible(fn (ExpenseScan $record): bool => ! $record->isPublished() && ! $record->isBusy()),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (ExpenseScan $record): bool => ! $record->isPublished() && ! $record->isBusy()),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
