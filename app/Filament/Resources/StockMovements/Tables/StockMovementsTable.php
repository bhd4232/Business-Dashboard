<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\StockMovement;
use App\Support\BanglaDigits;
use App\Support\RecordReference;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'warehouse', 'productVariant']))
            ->columns([
                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (StockMovement $record): ?string => $record->productVariant?->label() ?: $record->product?->sku),

                TextColumn::make('warehouse.name')
                    ->label(__('Warehouse'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(StockMovement::TYPES[$state] ?? ucfirst($state)))
                    ->color(fn (string $state): string => match ($state) {
                        'sale', 'damage' => 'danger',
                        'adjustment' => 'warning',
                        default => 'success',
                    }),

                TextColumn::make('signed_quantity')
                    ->label(__('Stock impact'))
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => BanglaDigits::localize(sprintf('%+d', $state)))
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),

                TextColumn::make('reason')
                    ->label(__('Reason'))
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::textForScreen($state))
                    ->limit(40)
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('damage_source')
                    ->label(__('Damage source'))
                    ->badge()
                    ->color('danger')
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::damageSources()[$state] ?? $state)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reference_type')
                    ->label(__('Reference'))
                    ->formatStateUsing(fn (?string $state, StockMovement $record): ?string => RecordReference::label($state, $record->reference_id))
                    ->placeholder(__('Manual'))
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.stock-movements.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-movement-card-cell']),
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
                    ->options(collect(StockMovement::TYPES)->map(fn (string $label): string => __($label))->all()),

                SelectFilter::make('damage_source')
                    ->label(__('Damage source'))
                    ->options(fn (): array => StockMovement::damageSources()),
            ])
            ->recordActions([
                ViewAction::make()
                    ->button()
                    ->color('primary'),
                ActionGroup::make([
                    EditAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (StockMovement $record): bool => StockMovementResource::canEdit($record)),
            ])
            ->emptyStateHeading(__('No stock movements'))
            ->emptyStateDescription(__('Stock changes will appear here as orders, purchases and manual entries are recorded.'))
            // No bulk delete (owner decision 2026-11-03, plan question 6): a stock movement is a row of the
            // stock ledger, and deleting one rewrites the stock history. A movement is corrected
            // with another movement (an adjustment), or goes with the order / purchase that made it.
            ->defaultSort('created_at', 'desc');
    }
}
