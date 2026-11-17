<?php

namespace App\Filament\Resources\ExpenseCategories\Tables;

use App\Models\ExpenseCategory;
use App\Support\GuardedDelete;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ExpenseCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Category'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (ExpenseCategory $record): string => Str::limit($record->description ?: $record->slug, 60)),

                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                ViewColumn::make('phone_card')
                    ->view('filament.expense-categories.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction()])]);
    }
}
