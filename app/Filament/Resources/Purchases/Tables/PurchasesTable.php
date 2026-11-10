<?php

namespace App\Filament\Resources\Purchases\Tables;

use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use App\Models\Purchase;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('supplier'))
            ->columns([
                TextColumn::make('purchase_number')
                    ->label('Purchase Number')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('purchase_date')
                    ->date()
                    ->sortable(),

                TextColumn::make('lc_number')
                    ->label('LC')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('pi_number')
                    ->label('PI')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('ci_number')
                    ->label('CI')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('total_amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),

                TextColumn::make('china_to_bd_cost_total')
                    ->label('China to BD Costs')
                    ->getStateUsing(fn (Purchase $record): float => $record->chinaToBdCostTotal())
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->toggleable(),

                TextColumn::make('landed_cost_total')
                    ->label('Landed Cost')
                    ->getStateUsing(fn (Purchase $record): float => $record->landedCostTotal())
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->toggleable(),

                TextColumn::make('landed_unit_costs')
                    ->label('Landed Unit Costs')
                    ->getStateUsing(fn (Purchase $record): string => $record->landedCostPerUnitSummary())
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('custom_costs')
                    ->label('Custom Fields')
                    ->getStateUsing(fn (Purchase $record): string => $record->customCostsSummary())
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('paid_amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('due_amount')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Purchase::STATUSES[$state] ?? str($state)->headline()->toString()))
                    ->color(fn (string $state): string => match ($state) {
                        'received' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('warehouse.name')
                    ->label(__('Warehouse'))
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(array_map(fn (string $label): string => __($label), Purchase::STATUSES)),

                SelectFilter::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable(),

                SelectFilter::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->relationship('warehouse', 'name')
                    ->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    PurchaseDocumentActions::make('pi'),
                    PurchaseDocumentActions::make('ci'),
                    PurchaseDocumentActions::make('pl'),
                ])
                    ->label(__('Documents'))
                    ->icon('heroicon-o-printer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
