<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Models\StockMovement;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'warehouse']))
            ->columns([
                TextColumn::make('warehouse.name')
                    ->label(__('Warehouse'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(StockMovement::TYPES)[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'sale', 'damage' => 'danger',
                        'adjustment' => 'warning',
                        default => 'success',
                    }),

                TextColumn::make('quantity')
                    ->label(__('Quantity'))
                    ->sortable(),

                TextColumn::make('signed_quantity')
                    ->label(__('Stock Impact'))
                    ->badge()
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),

                TextColumn::make('damage_source')
                    ->label(__('Damage source'))
                    ->badge()
                    ->color('danger')
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::damageSources()[$state] ?? $state)
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('reason')
                    ->label(__('Reason'))
                    ->limit(40)
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('reference_type')
                    ->label(__('Reference'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reference_id')
                    ->label(__('Reference ID'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->relationship('warehouse', 'name')
                    ->searchable(),

                SelectFilter::make('product_id')
                    ->label(__('Product'))
                    ->relationship('product', 'name')
                    ->searchable(),

                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(Lang::map(StockMovement::TYPES)),

                SelectFilter::make('damage_source')
                    ->label(__('Damage source'))
                    ->options(fn (): array => StockMovement::damageSources()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            // No bulk delete (owner decision 2026-11-03, plan question 6): a stock movement is a row of
            // the stock ledger, and deleting one rewrites the stock history. A movement is corrected
            // with another movement (an adjustment), or goes with the order / purchase that made it.
            ->defaultSort('created_at', 'desc');
    }
}
