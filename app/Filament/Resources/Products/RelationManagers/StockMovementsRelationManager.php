<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\StockMovement;
use App\Support\BanglaDigits;
use App\Support\Lang;
use App\Support\RecordReference;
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
        // A phone shows the date, the kind and what it did to stock; "View" opens the rest.
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime()
                    ->wrap()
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
                    ->formatStateUsing(fn (int|string $state): string => BanglaDigits::localize((string) $state))
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('signed_quantity')
                    ->label(__('Stock Impact'))
                    ->wrapHeader()
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => BanglaDigits::localize(sprintf('%+d', $state)))
                    ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),

                TextColumn::make('damage_source')
                    ->label(__('Damage source'))
                    ->badge()
                    ->color('danger')
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::damageSources()[$state] ?? $state)
                    ->placeholder('-')
                    ->toggleable()
                    ->visibleFrom('md'),

                TextColumn::make('reason')
                    ->label(__('Reason'))
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::textForScreen($state))
                    ->limit(40)
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable()
                    ->visibleFrom('md'),

                TextColumn::make('reference_type')
                    ->label(__('Reference'))
                    ->formatStateUsing(fn (?string $state, StockMovement $record): ?string => RecordReference::label($state, $record->reference_id))
                    ->placeholder(__('Manual'))
                    ->toggleable()
                    ->visibleFrom('md'),

                TextColumn::make('note')
                    ->label(__('Note'))
                    ->formatStateUsing(fn (?string $state): ?string => StockMovement::textForScreen($state))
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
