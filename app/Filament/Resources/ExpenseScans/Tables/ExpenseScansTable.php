<?php

namespace App\Filament\Resources\ExpenseScans\Tables;

use App\Models\ExpenseScan;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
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
            ->columns([
                TextColumn::make('id')->label(__('Scan #'))->sortable(),
                TextColumn::make('created_at')->label(__('Uploaded'))->dateTime()->sortable(),
                TextColumn::make('user.name')->label(__('Uploaded by'))->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(ExpenseScan::STATUSES)[$state] ?? $state)
                    ->color(fn (string $state): string => ExpenseScan::statusColor($state)),
                TextColumn::make('items_count')->label(__('Lines')),
                TextColumn::make('items_sum_amount')->label(__('Total'))->moneyWithoutTrailingZeroes('BDT')->placeholder('—'),
                TextColumn::make('published_at')->label(__('Published'))->dateTime()->sortable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Lang::map(ExpenseScan::STATUSES)),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->label(__('Review')),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
