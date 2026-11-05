<?php

namespace App\Filament\Resources\Purchases\Schemas;

use App\Filament\Resources\Purchases\Support\PurchaseWizardData;
use App\Models\Product;
use App\Models\Purchase;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Str;

/**
 * The "Create purchase" page as five short steps (owner request 2026-11-05, design Option B): Supplier, Items, Costs,
 * Trade documents (optional) and Review. It reuses the field definitions and the total rules of {@see PurchaseForm}, so a
 * purchase made here is saved exactly like one made in the edit form; only the layout and the way products are added differ.
 */
class PurchaseWizard extends PurchaseForm
{
    /** Status choices on a new purchase — Cancelled makes no sense before anything exists. */
    public const NEW_STATUSES = ['draft' => 'Draft', 'received' => 'Received'];

    /**
     * @return array<int, Step>
     */
    public static function steps(): array
    {
        return [
            self::supplierStep(),
            self::itemsStep(),
            self::costsStep(),
            self::tradeStep(),
            self::reviewStep(),
        ];
    }

    protected static function supplierStep(): Step
    {
        return Step::make(__('Supplier'))
            ->key('supplier')
            ->description(__('Who you buy from'))
            ->icon('heroicon-o-building-storefront')
            ->schema([
                self::supplierField(),

                DatePicker::make('purchase_date')
                    ->label(__('Purchase Date'))
                    ->default(now())
                    ->required(),

                TextInput::make('purchase_number')
                    ->label(__('Purchase Number'))
                    ->default(fn (): string => Purchase::nextPurchaseNumber())
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
            ])
            ->columns(['default' => 1, 'md' => 2]);
    }

    protected static function itemsStep(): Step
    {
        return Step::make(__('Items'))
            ->key('items')
            ->description(__('What you buy'))
            ->icon('heroicon-o-cube')
            ->schema([
                Select::make('product_search')
                    ->label(__('Add a product'))
                    ->placeholder(__('Search by name, SKU or brand'))
                    ->prefixIcon('heroicon-o-magnifying-glass')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchProducts($search))
                    ->getOptionLabelUsing(fn ($value): ?string => self::productLabel(Product::query()->find($value)))
                    ->actionSchemaModel(Product::class)
                    ->createOptionForm(self::productCreateForm())
                    ->createOptionUsing(fn (array $data): int => self::createProduct($data))
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set, $state) => self::addProductRow($get, $set, $state))
                    ->columnSpanFull(),

                Repeater::make('items')
                    ->label(__('Products on this purchase'))
                    ->relationship()
                    ->schema([
                        Hidden::make('product_id')->required(),

                        TextInput::make('quantity')
                            ->label(__('Quantity'))
                            ->integer()
                            ->minValue(1)
                            ->default(1)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                self::setItemSubtotal($get, $set);
                                self::setPurchaseTotalsFromRepeater($get, $set);
                            }),

                        TextInput::make('unit_cost')
                            ->label(__('Unit cost'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                self::setItemSubtotal($get, $set);
                                self::setPurchaseTotalsFromRepeater($get, $set);
                            }),

                        TextInput::make('subtotal')
                            ->label(__('Subtotal'))
                            ->numeric()
                            ->prefix('৳')
                            ->readOnly(),

                        Section::make(__('More details'))
                            ->description(__('Short and damaged pieces, HS code, FOB price and weights — all optional.'))
                            ->collapsible()
                            ->collapsed()
                            ->compact()
                            ->columnSpanFull()
                            ->columns(['default' => 1, 'md' => 3])
                            ->schema(self::itemDetailFields()),
                    ])
                    ->columns(['default' => 1, 'md' => 3])
                    ->itemLabel(fn (array $state): string => PurchaseWizardData::itemTitle($state['product_id'] ?? null))
                    ->defaultItems(0)
                    ->minItems(1)
                    ->validationMessages([
                        'min' => __('Add at least one product.'),
                        'required' => __('Add at least one product.'),
                    ])
                    ->addable(false)
                    ->reorderable(false)
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set))
                    ->columnSpanFull(),

                View::make('filament.purchases.wizard-items')
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }

    protected static function costsStep(): Step
    {
        return Step::make(__('Costs'))
            ->key('costs')
            ->description(__('China to Bangladesh'))
            ->icon('heroicon-o-truck')
            ->schema([
                Section::make(__('China to BD Costs'))
                    ->description(__('Leave a cost at 0 if it does not apply to this purchase.'))
                    ->schema([
                        ...self::chinaToBdCostFields(),
                        Actions::make([
                            self::addCustomCostFieldAction(),
                        ])->columnSpanFull(),
                        self::customCostsRepeater(),
                    ])
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3]),

                Section::make(__('Costs After Arrival'))
                    ->description(__('Packaging, ad and other costs paid per product after the goods reached the house. They feed the Supplier Report and do not change the purchase total.'))
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        self::productCostsRepeater(),
                    ]),
            ])
            ->columns(1);
    }

    protected static function tradeStep(): Step
    {
        return Step::make(__('Trade documents'))
            ->key('trade')
            ->description(__('Optional'))
            ->icon('heroicon-o-document-text')
            ->schema([
                Section::make(__('Trade Documents'))
                    ->description(__('Feeds the printable PI / CI / PL documents (Purchase > Generate PI/CI/PL). CI and PL also need Delivery Terms, Port of Loading, and Port of Discharge filled in below before they can be generated.'))
                    ->schema(self::tradeDocumentFields())
                    ->columns(['default' => 1, 'md' => 2]),

                Section::make(__('Document Tracking'))
                    ->collapsible()
                    ->collapsed()
                    ->schema(self::documentNumberFields())
                    ->columns(['default' => 1, 'md' => 3]),
            ])
            ->columns(1);
    }

    protected static function reviewStep(): Step
    {
        return Step::make(__('Review'))
            ->key('review')
            ->description(__('Check and create'))
            ->icon('heroicon-o-check-circle')
            ->schema([
                View::make('filament.purchases.wizard-review')
                    ->columnSpanFull(),

                Section::make(__('Status'))
                    ->schema([
                        ToggleButtons::make('status')
                            ->hiddenLabel()
                            ->options(array_map(fn (string $label): string => __($label), self::NEW_STATUSES))
                            ->default('draft')
                            ->inline()
                            ->grouped()
                            ->required()
                            ->live(),

                        View::make('filament.purchases.wizard-status-hint'),

                        Toggle::make('update_cost_price')
                            ->label(__('Update product cost price'))
                            ->default(false),
                    ])
                    ->columns(1),

                Section::make(__('Totals'))
                    ->schema([
                        // Worked out by setPurchaseTotals() and shown in the summary above; kept as hidden state so they are saved.
                        Hidden::make('subtotal'),
                        Hidden::make('total_amount'),
                        Hidden::make('due_amount'),

                        TextInput::make('discount')
                            ->label(__('Discount'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),

                        TextInput::make('vat')
                            ->label(__('VAT'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),

                        TextInput::make('paid_amount')
                            ->label(__('Paid now'))
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->minValue(0)
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make(__('Note'))
                    ->description(__('Optional'))
                    ->collapsible()
                    ->schema([
                        Textarea::make('note')
                            ->hiddenLabel()
                            ->rows(3),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * The optional fields of one item card (folded under "More details").
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    protected static function itemDetailFields(): array
    {
        return [
            TextInput::make('short_quantity')
                ->label(__('Short Qty'))
                ->integer()
                ->minValue(0)
                ->default(0)
                ->helperText(__('Billed but not delivered.')),

            TextInput::make('damaged_quantity')
                ->label(__('Damaged Qty'))
                ->integer()
                ->minValue(0)
                ->default(0)
                ->helperText(__('Delivered but not sellable.')),

            TextInput::make('hs_code')
                ->label(__('HS Code'))
                ->helperText(__('Defaults from the product; override per purchase if needed.'))
                ->maxLength(50),

            TextInput::make('fob_unit_price_usd')
                ->label(__('FOB Price (USD)'))
                ->numeric()
                ->prefix('$')
                ->minValue(0),

            TextInput::make('spec_note')
                ->label(__('Spec / Model Note'))
                ->placeholder(__('e.g. 7.5L 220V 1850W'))
                ->maxLength(255),

            TextInput::make('net_weight_kg')
                ->label(__('Net Weight (kg)'))
                ->numeric()
                ->minValue(0)
                ->step('0.001'),

            TextInput::make('gross_weight_kg')
                ->label(__('Gross Weight (kg)'))
                ->numeric()
                ->minValue(0)
                ->step('0.001'),
        ];
    }

    /**
     * Active products matching the typed words (name, SKU, barcode or brand), newest names first in the list.
     *
     * @return array<int|string, string>
     */
    protected static function searchProducts(string $search): array
    {
        $term = trim($search);

        return Product::query()
            ->where('is_active', true)
            ->when($term !== '', fn ($query) => $query->where(function ($query) use ($term): void {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';

                $query->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhere('brand', 'like', $like);
            }))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (Product $product): array => [$product->getKey() => self::productLabel($product)])
            ->all();
    }

    protected static function productLabel(?Product $product): ?string
    {
        if (! $product) {
            return null;
        }

        return collect([
            $product->name,
            $product->sku ? "SKU: {$product->sku}" : null,
            $product->brand ? "Brand: {$product->brand}" : null,
        ])->filter()->join(' | ');
    }

    /**
     * Adds the picked product as a new item card (quantity 1, the product's cost price) and clears the search box.
     */
    protected static function addProductRow(Get $get, Set $set, mixed $productId): void
    {
        if (blank($productId)) {
            return;
        }

        $set('product_search', null);

        $product = Product::query()->find($productId);

        if (! $product) {
            return;
        }

        $unitCost = (float) ($product->cost_price ?? 0);
        $items = $get('items') ?? [];

        $items[(string) Str::uuid()] = [
            'product_id' => $product->getKey(),
            'quantity' => 1,
            'short_quantity' => 0,
            'damaged_quantity' => 0,
            'unit_cost' => $unitCost,
            'subtotal' => $unitCost,
            'hs_code' => $product->hs_code,
            'spec_note' => null,
            'fob_unit_price_usd' => null,
            'net_weight_kg' => null,
            'gross_weight_kg' => null,
        ];

        $set('items', $items);
        self::setPurchaseTotals($get, $set);
    }
}
