<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Models\Supplier;
use App\Support\BanglaDigits;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('purchases'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Supplier $record): string => $record->company_name ?: __('No company')),

                TextColumn::make('phone')
                    ->label(__('Contact'))
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn (Supplier $record): string => $record->email ?: __('No email')),

                TextColumn::make('current_balance')
                    ->label(__('Balance'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (Supplier $record): string => trans_choice(':count purchase|:count purchases', (int) $record->purchases_count, ['count' => BanglaDigits::numberFormat((int) $record->purchases_count)])),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                ViewColumn::make('phone_card')
                    ->view('filament.suppliers.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('Active status'))
                    ->trueLabel(__('Active suppliers'))
                    ->falseLabel(__('Inactive suppliers')),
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
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }
}
