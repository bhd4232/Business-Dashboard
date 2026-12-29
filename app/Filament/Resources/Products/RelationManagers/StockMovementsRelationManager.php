<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\StockMovement;
use App\Support\Lang;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StockMovementsRelationManager extends ProductLedgerRelationManager
{
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Stock Movement History');
    }

    public function ledgerCount(): int
    {
        return $this->getOwnerRecord()->stockMovements()->count();
    }

    public function ledgerSummary(int $count): string
    {
        return trans_choice(':count stock movement|:count stock movements', $count, ['count' => $count]);
    }

    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stock Movement History';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime()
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
                    ->label(__('Entered Quantity'))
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
                    ->placeholder(__('Manual'))
                    ->toggleable(),

                TextColumn::make('reference_id')
                    ->label(__('Reference ID'))
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('note')
                    ->label(__('Note'))
                    ->limit(50)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
