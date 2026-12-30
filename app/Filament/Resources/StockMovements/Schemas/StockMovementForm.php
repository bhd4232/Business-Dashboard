<?php

namespace App\Filament\Resources\StockMovements\Schemas;

use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Support\RecordReference;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class StockMovementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Movement details'))
                    ->icon('heroicon-o-arrows-right-left')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('warehouse_id')
                            ->label(__('Warehouse'))
                            ->relationship('warehouse', 'name')
                            ->default(fn (): ?int => Warehouse::defaultIdForCompany(app(CompanyContext::class)->id()))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->infoTip(__('The physical place where this stock sits. A sale or damage takes the pieces from this warehouse only.')),

                        Select::make('product_id')
                            ->label(__('Product'))
                            ->relationship('product', 'name')
                            ->searchable()
                            ->required(),

                        Select::make('type')
                            ->label(__('Type'))
                            ->options(collect(StockMovement::userSelectableTypes())->map(fn (string $label): string => __($label))->all())
                            ->live()
                            ->required(),

                        TextInput::make('quantity')
                            ->label(__('Quantity'))
                            ->integer()
                            ->required()
                            ->minValue(fn (Get $get): ?int => $get('type') === 'adjustment' ? null : 1)
                            ->infoTip(fn (Get $get): string => match ($get('type')) {
                                'adjustment' => __('Use a signed non-zero value: positive adds stock, negative removes stock.'),
                                'damage' => __('Use a positive quantity — the pieces damaged/written off.'),
                                default => __('Use a positive quantity. Sales are automatically counted as outgoing stock.'),
                            }),

                        TextInput::make('reason')
                            ->label(__('Reason'))
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => in_array($get('type'), ['adjustment', 'damage'], true))
                            ->infoTip(fn (Get $get): string => match ($get('type')) {
                                'adjustment' => __('Required when stock is manually adjusted.'),
                                'damage' => __('Required — explain how the stock was damaged.'),
                                default => __('Optional context for this stock movement.'),
                            }),

                        Select::make('damage_source')
                            ->label(__('Damage source'))
                            ->options(fn (): array => StockMovement::damageSources())
                            ->native(false)
                            ->visible(fn (Get $get): bool => $get('type') === 'damage')
                            ->required(fn (Get $get): bool => $get('type') === 'damage')
                            ->infoTip(__('Pick "Customer return damage" for pieces a customer sent back damaged and "Shipment damage" for pieces found damaged when a shipment was opened.')),

                        // The order or purchase that moved the stock: set by the system, so it is only shown.
                        TextEntry::make('reference')
                            ->label(__('Reference'))
                            ->state(fn (?StockMovement $record): ?string => RecordReference::label($record?->reference_type, $record?->reference_id))
                            ->visible(fn (?StockMovement $record): bool => filled($record?->reference_type)),

                        Textarea::make('note')
                            ->label(__('Note'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(['default' => 1, 'md' => 2]),
            ]);
    }
}
