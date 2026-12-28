<?php

namespace App\Filament\Resources\Quotations\Schemas;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quotation;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use App\Services\Crm\QuotationService;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use App\Support\Lang;

class QuotationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Group::make([
                            Section::make(__('Quotation'))
                                ->icon('heroicon-o-document-text')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                ->schema([
                                    Select::make('lead_id')
                                        ->label(__('Lead'))
                                        ->relationship('lead', 'name')
                                        ->searchable(['name', 'phone'])
                                        ->preload(),

                                    Select::make('customer_id')
                                        ->label(__('Customer'))
                                        ->relationship('customer', 'name')
                                        ->searchable(['name', 'phone'])
                                        ->preload()
                                        ->infoTip(__('Leave blank for a new lead — the lead is converted to a customer on order.')),

                                    Select::make('status')
                                        ->label(__('Status'))
                                        ->options(Lang::map(Quotation::STATUSES))
                                        ->default('draft')
                                        ->required()
                                        ->native(false),

                                    DatePicker::make('valid_until')
                                        ->label(__('Valid until'))
                                        ->default(now()->addDays(7)),

                                    Select::make('price_type')
                                        ->label(__('Price'))
                                        ->options(Lang::map(Quotation::PRICE_TYPES))
                                        ->default('retail')
                                        ->required()
                                        ->native(false)
                                        ->infoTip(__('Retail or wholesale: a product picked after this gets that price. You can still change every price.')),
                                ])
                                ->columns(2),

                            Section::make(__('Items'))
                                ->icon('heroicon-o-shopping-bag')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-items'])
                                ->schema([
                                    Repeater::make('items')
                                        ->relationship()
                                        ->schema([
                                            Select::make('product_id')
                                                ->label(__('Product'))
                                                ->columnSpan(['default' => 2])
                                                ->relationship('product', 'name', fn ($query) => $query->where('is_active', true))
                                                ->searchable()
                                                ->live()
                                                ->required()
                                                ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                                                    $product = Product::find($state);

                                                    if (! $product) {
                                                        return;
                                                    }

                                                    $price = app(QuotationService::class)->suggestedUnitPrice($product, null, max(1, (int) ($get('quantity') ?? 1)), (string) ($get('../../price_type') ?? 'retail'));
                                                    $set('product_variant_id', null);
                                                    $set('variant_label', null);
                                                    $set('model', $product->model_number);
                                                    $set('unit', $product->unit ?: 'pcs');
                                                    $set('unit_price', $price);
                                                    $set('subtotal', (int) ($get('quantity') ?? 0) * $price);
                                                    self::setQuotationTotals($get, $set, '../../');
                                                }),

                                            Select::make('product_variant_id')
                                                ->label(__('Variation'))
                                                ->columnSpan(['default' => 2])
                                                ->options(function (Get $get): array {
                                                    $product = Product::query()->with('activeVariants')->find($get('product_id'));

                                                    if (! $product?->has_variants) {
                                                        return [];
                                                    }

                                                    return $product->activeVariants
                                                        ->mapWithKeys(fn (ProductVariant $variant): array => [
                                                            $variant->getKey() => $variant->label(),
                                                        ])
                                                        ->all();
                                                })
                                                ->visible(fn (Get $get): bool => (bool) Product::query()->whereKey($get('product_id'))->value('has_variants'))
                                                ->live()
                                                ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                                                    $variant = ProductVariant::query()->find($state);

                                                    if (! $variant) {
                                                        $set('variant_label', null);

                                                        return;
                                                    }

                                                    $price = app(QuotationService::class)->suggestedUnitPrice($variant->product, $variant, max(1, (int) ($get('quantity') ?? 1)), (string) ($get('../../price_type') ?? 'retail'));
                                                    $set('variant_label', $variant->label());
                                                    $set('unit_price', $price);
                                                    $set('subtotal', (int) ($get('quantity') ?? 0) * $price);
                                                    self::setQuotationTotals($get, $set, '../../');
                                                }),

                                            Hidden::make('variant_label'),

                                            TextInput::make('quantity')
                                                ->label(__('Quantity'))
                                                ->integer()
                                                ->minValue(1)
                                                ->default(1)
                                                ->required()
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(function (Get $get, Set $set): void {
                                                    $set('subtotal', (int) ($get('quantity') ?? 0) * (float) ($get('unit_price') ?? 0));
                                                    self::setQuotationTotals($get, $set, '../../');
                                                }),

                                            TextInput::make('unit_price')
                                                ->label(__('Unit price'))
                                                ->numeric()
                                                ->prefix('৳')
                                                ->minValue(0)
                                                ->required()
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(function (Get $get, Set $set): void {
                                                    $set('subtotal', (int) ($get('quantity') ?? 0) * (float) ($get('unit_price') ?? 0));
                                                    self::setQuotationTotals($get, $set, '../../');
                                                }),

                                            TextInput::make('subtotal')
                                                ->label(__('Subtotal'))
                                                ->numeric()
                                                ->prefix('৳')
                                                ->readOnly(),

                                            TextInput::make('model')
                                                ->label(__('Model'))
                                                ->maxLength(120),

                                            Select::make('unit')
                                                ->label(__('Unit'))
                                                ->options(array_combine(QuotationService::UNITS, QuotationService::UNITS))
                                                ->default('pcs')
                                                ->native(false),
                                        ])
                                        ->columns(['default' => 2, 'md' => 4])
                                        ->defaultItems(1)
                                        ->addActionLabel(__('Add item'))
                                        ->reorderable(false)
                                        ->hiddenLabel()
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setQuotationTotals($get, $set))
                                        ->columnSpanFull(),
                                ])
                                ->columns(1),

                            Section::make(__('Terms and reference'))
                                ->icon('heroicon-o-ellipsis-horizontal-circle')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                ->collapsible()
                                // Closed while there is nothing in it; a quotation that has any of these opens with them.
                                ->collapsed(fn (?Quotation $record): bool => ! $record || collect([
                                    'referred_by', 'customer_source', 'required_by', 'payment_terms', 'delivery_terms', 'notes',
                                ])->every(fn (string $field): bool => blank($record->{$field})))
                                ->schema([
                                    TextInput::make('referred_by')
                                        ->label(__('Reference (who sent the customer)'))
                                        ->maxLength(190),

                                    Select::make('customer_source')
                                        ->label(__('Where the customer came from'))
                                        ->options(Lang::map(Customer::SOURCES))
                                        ->native(false),

                                    TextInput::make('required_by')
                                        ->label(__('Needed by'))
                                        ->datalist(QuotationService::REQUIRED_BY)
                                        ->maxLength(120),

                                    TextInput::make('payment_terms')
                                        ->label(__('Payment terms'))
                                        ->datalist(QuotationService::PAYMENT_TERMS)
                                        ->maxLength(255),

                                    TextInput::make('delivery_terms')
                                        ->label(__('Delivery terms'))
                                        ->datalist(QuotationService::DELIVERY_TERMS)
                                        ->maxLength(255),

                                    Textarea::make('notes')
                                        ->label(__('Details'))
                                        ->rows(3)
                                        ->maxLength(4000)
                                        ->columnSpanFull(),
                                ])
                                ->columns(2),
                        ])
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'zz-pe-main']),

                        Group::make([
                            Section::make(__('Totals'))
                                ->icon('heroicon-o-calculator')
                                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-totals'])
                                ->schema([
                                    TextInput::make('discount_amount')
                                        ->label(__('Discount'))
                                        ->numeric()
                                        ->prefix('৳')
                                        ->default(0)
                                        ->minValue(0)
                                        ->required()
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setQuotationTotals($get, $set)),

                                    TextInput::make('total_amount')
                                        ->label(__('Total'))
                                        ->numeric()
                                        ->prefix('৳')
                                        ->readOnly(),
                                ])
                                ->columns(1),
                        ])
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'zz-pe-side']),
                    ]),
            ]);
    }

    protected static function setQuotationTotals(Get $get, Set $set, string $prefix = ''): void
    {
        $items = $get($prefix.'items') ?? [];
        $subtotal = collect($items)
            ->sum(fn (array $item): float => (int) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0));

        $set($prefix.'total_amount', max($subtotal - (float) ($get($prefix.'discount_amount') ?? 0), 0));
    }
}
