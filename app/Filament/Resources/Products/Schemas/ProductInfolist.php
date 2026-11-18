<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Product;
use App\Support\CompanyMedia;
use App\Support\MoneyFormatter;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Support\Lang;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Product Details'))
                    ->columnSpanFull()
                    ->schema([
                        ImageEntry::make('image')
                            ->label(__('Image'))
                            ->state(fn (Product $record): ?string => CompanyMedia::filamentPublicUrl($record->image, $record))
                            ->height(120)
                            ->square(),

                        TextEntry::make('name')
                            ->label(__('Product Name')),

                        TextEntry::make('category.name')
                            ->label(__('Category'))
                            ->placeholder(__('No category')),

                        TextEntry::make('sku')
                            ->label(__('SKU')),

                        TextEntry::make('barcode')
                            ->label(__('Barcode'))
                            ->placeholder(__('No barcode')),

                        TextEntry::make('brand')
                            ->label(__('Brand'))
                            ->placeholder(__('No brand')),

                        TextEntry::make('unit')
                            ->label(__('Unit')),

                        IconEntry::make('is_active')
                            ->label(__('Active'))
                            ->boolean(),

                        TextEntry::make('status')
                            ->label(__('Status'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => Lang::map(Product::STATUSES)[$state] ?? Lang::map(Product::STATUSES)[Product::STATUS_AVAILABLE])
                            ->color(fn (?string $state): string => $state === Product::STATUS_COMING_SOON ? 'warning' : 'success'),
                    ])
                    ->columns(2),

                Section::make(__('Pricing and Inventory'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('cost_price')
                            ->label(__('Cost Price'))
                            ->formatStateUsing(fn ($state) => $state === null ? 'Not set' : MoneyFormatter::screenCurrency((float) $state)),

                        TextEntry::make('sale_price')
                            ->label(__('Sale Price'))
                            ->formatStateUsing(fn ($state, $record) => MoneyFormatter::screenCurrency((float) $record->selling_price)),

                        TextEntry::make('stock')
                            ->label(__('Current Stock'))
                            ->badge()
                            ->color(fn ($record): string => $record->isLowStock() ? 'danger' : 'success'),

                        TextEntry::make('reorder_level')
                            ->label(__('Reorder Level'))
                            ->badge()
                            ->color('gray'),

                        TextEntry::make('vat_rate')
                            ->label(__('VAT Rate'))
                            ->formatStateUsing(fn ($state) => MoneyFormatter::screenNumber((float) $state).'%'),
                    ])
                    ->columns(2),

                Section::make(__('Description'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('description')
                            ->label(__('Description'))
                            ->placeholder(__('No description'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
