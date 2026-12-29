<?php

namespace App\Filament\Resources\Expenses\Tables;

use App\Models\Expense;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ExpensesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category', 'account', 'supplier']))
            ->columns([
                TextColumn::make('expense_number')
                    ->label(__('Expense'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Expense $record): string => trim(\App\Support\LocalTime::date($record->expense_date).' · '.($record->reference ?: __('No reference')))),

                TextColumn::make('category.name')
                    ->label(__('Category'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Expense $record): string => $record->account?->name ?: __('No account')),

                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn (Expense $record): string => $record->supplier_cost_type ? __(Expense::SUPPLIER_COST_TYPES[$record->supplier_cost_type] ?? $record->supplier_cost_type) : __('No supplier cost')),

                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (Expense $record): string => $record->note ? \Illuminate\Support\Str::limit($record->note, 40) : __('Paid from account')),

                ViewColumn::make('phone_card')
                    ->view('filament.expenses.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('expense_category_id')->label(__('Category'))->relationship('category', 'name')->searchable(),
                SelectFilter::make('account_id')->label(__('Account'))->relationship('account', 'name')->searchable(),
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
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('expense_date', 'desc');
    }
}
