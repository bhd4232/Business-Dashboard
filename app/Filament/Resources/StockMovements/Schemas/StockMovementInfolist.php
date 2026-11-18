<?php

namespace App\Filament\Resources\StockMovements\Schemas;

use App\Models\StockMovement;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Support\Lang;

class StockMovementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Movement Details'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('warehouse.name')
                            ->label(__('Warehouse')),

                        TextEntry::make('product.name')
                            ->label(__('Product')),

                        TextEntry::make('type')
                            ->label(__('Type'))
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => Lang::map(StockMovement::TYPES)[$state] ?? ucfirst($state)),

                        TextEntry::make('quantity')
                            ->label(__('Entered Quantity')),

                        TextEntry::make('signed_quantity')
                            ->label(__('Stock Impact'))
                            ->badge()
                            ->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),

                        TextEntry::make('reason')
                            ->label(__('Adjustment Reason'))
                            ->placeholder(__('No reason')),

                        TextEntry::make('reference_type')
                            ->label(__('Reference Type'))
                            ->placeholder(__('No reference')),

                        TextEntry::make('reference_id')
                            ->label(__('Reference ID'))
                            ->placeholder(__('No reference')),

                        TextEntry::make('note')
                            ->label(__('Note'))
                            ->placeholder(__('No note'))
                            ->columnSpanFull(),

                        TextEntry::make('created_at')
                            ->label(__('Created'))
                            ->dateTime(),
                    ])
                    ->columns(2),
            ]);
    }
}
