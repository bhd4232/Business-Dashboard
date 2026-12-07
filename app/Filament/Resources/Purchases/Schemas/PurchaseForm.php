<?php

namespace App\Filament\Resources\Purchases\Schemas;

use App\Filament\Forms\Components\EmailInput;
use App\Filament\Forms\Components\PhoneInput;
use App\Filament\Resources\Purchases\Support\PurchaseWizardData;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Support\CompanyScopedUnique;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PurchaseForm
{
    /**
     * The edit page (owner request 2026-11-05, redesign): a header card with the live status and totals, a main column
     * (supplier and date, item cards, costs, trade documents, note) and a side column that stays in view on a wide
     * screen (status, discount / VAT / paid, live summary). Field names and saving rules are the same as before; only the
     * layout changed. The create page uses {@see PurchaseWizard} instead.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.purchases.edit-head')
                    ->columnSpanFull(),

                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Group::make(self::editMainSections())
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'zz-pe-main']),

                        Group::make(self::editSideSections())
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'zz-pe-side']),
                    ]),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    protected static function editMainSections(): array
    {
        return [
            Section::make(__('Supplier and date'))
                ->icon('heroicon-o-building-storefront')
                ->schema([
                    self::supplierField()->columnSpanFull(),

                    DatePicker::make('purchase_date')
                        ->label(__('Purchase Date'))
                        ->default(now())
                        ->required(),

                    self::warehouseField(),

                    TextInput::make('purchase_number')
                        ->label(__('Purchase Number'))
                        ->default(fn (): string => Purchase::nextPurchaseNumber())
                        ->required()
                        ->unique(ignoreRecord: true)
                        // A purchase in Trash still holds its number (the unique index is unchanged).
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                        ->maxLength(255),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Items'))
                ->icon('heroicon-o-cube')
                ->schema([
                    self::productSearchField(),

                    self::itemCardsRepeater(withLandedCost: true),

                    View::make('filament.purchases.wizard-items')
                        ->columnSpanFull(),
                ])
                ->columns(1),

            Section::make(__('China to BD Costs'))
                ->icon('heroicon-o-truck')
                ->infoTip(__('Leave a cost at 0 if it does not apply to this purchase.'))
                ->collapsible()
                ->schema([
                    ...self::chinaToBdCostFields(),
                    Actions::make([
                        self::addCustomCostFieldAction(),
                    ])->columnSpanFull(),
                    self::customCostsRepeater(),
                ])
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 3]),

            Section::make(__('Costs After Arrival'))
                ->infoTip(__('Packaging, ad and other costs paid per product after the goods reached the house. They feed the Supplier Report and do not change the purchase total.'))
                ->collapsible()
                ->collapsed(fn (?Purchase $record): bool => blank($record?->product_costs))
                ->schema([
                    self::productCostsRepeater(),
                ]),

            Section::make(__('Trade Documents'))
                ->icon('heroicon-o-document-text')
                ->infoTip(__('Feeds the printable PI / CI / PL documents (Purchase > Generate PI/CI/PL). CI and PL also need Delivery Terms, Port of Loading, and Port of Discharge filled in below before they can be generated.'))
                ->collapsible()
                ->collapsed()
                ->schema(self::tradeDocumentFields())
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Document Tracking'))
                ->collapsible()
                ->collapsed()
                ->schema(self::documentNumberFields())
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 3]),

            Section::make(__('Note'))
                ->collapsible()
                ->schema([
                    Textarea::make('note')
                        ->hiddenLabel()
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
        ];
    }

    /**
     * @return array<int, Component>
     */
    protected static function editSideSections(): array
    {
        return [
            Section::make(__('Status'))
                ->schema([
                    Select::make('status')
                        ->hiddenLabel()
                        ->options(array_map(fn (string $label): string => __($label), Purchase::STATUSES))
                        ->disabled()
                        ->dehydrated(false)
                        ->native(false)
                        ->infoTip(__('Use "Move to next step" on the purchase page. The purchase follows the import milestones; stock is added only when it is Received.')),

                    Toggle::make('update_cost_price')
                        ->label(__('Update product cost price'))
                        ->default(false),
                ])
                ->columns(1),

            Section::make(__('Payment'))
                ->schema([
                    // Worked out by setPurchaseTotals() and shown in the summary below; kept as hidden state so they are saved.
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
                        ->label(__('Paid'))
                        ->columnSpan(['default' => 1, 'sm' => 1, 'lg' => 2])
                        ->numeric()
                        ->prefix('৳')
                        ->default(0)
                        ->minValue(0)
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)),

                    View::make('filament.purchases.edit-summary')
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'sm' => 3, 'lg' => 2]),
        ];
    }

    protected static function warehouseField(): Select
    {
        return Select::make('warehouse_id')
            ->label(__('Warehouse'))
            ->options(function (?Purchase $record): array {
                $companyId = app(CompanyContext::class)->id();

                return Warehouse::query()
                    ->where('company_id', $companyId)
                    ->where(fn ($query) => $query
                        ->where('is_active', true)
                        ->when($record?->warehouse_id, fn ($query, $warehouseId) => $query->orWhere('id', $warehouseId)))
                    ->orderByDesc('is_default')
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                    ->mapWithKeys(fn (Warehouse $warehouse): array => [
                        $warehouse->getKey() => $warehouse->name.($warehouse->is_default ? ' ('.__('Default').')' : ''),
                    ])
                    ->all();
            })
            ->default(fn (): ?int => Warehouse::defaultIdForCompany(app(CompanyContext::class)->id()))
            ->searchable()
            ->native(false)
            ->required()
            ->infoTip(__('The warehouse this purchase is unloaded into when it is received. Stock is booked here only on the last step.'));
    }

    protected static function supplierField(): Select
    {
        return Select::make('supplier_id')
            ->label(__('Supplier'))
            ->relationship('supplier', 'name', fn ($query) => $query->where('is_active', true))
            ->searchable(['name', 'phone', 'company_name'])
            ->preload()
            // Live, so the Review step (which reads the server's copy of the form) shows the chosen supplier.
            ->live()
            ->getOptionLabelFromRecordUsing(fn (Supplier $record): string => collect([
                $record->name,
                $record->phone ? "Phone: {$record->phone}" : null,
                $record->company_name ? "Company: {$record->company_name}" : null,
            ])->filter()->join(' | '))
            ->createOptionForm([
                TextInput::make('name')
                    ->label(__('Supplier Name'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('company_name')
                    ->label(__('Company Name'))
                    ->maxLength(255),

                PhoneInput::make(),

                EmailInput::make(),

                TextInput::make('opening_balance')
                    ->numeric()
                    ->prefix('৳')
                    ->default(0)
                    ->required(),

                Textarea::make('address')
                    ->label(__('Address'))
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->createOptionUsing(function (array $data): int {
                return Supplier::query()->create([
                    'name' => $data['name'],
                    'company_name' => $data['company_name'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'address' => $data['address'] ?? null,
                    'opening_balance' => $data['opening_balance'] ?? 0,
                    'current_balance' => $data['opening_balance'] ?? 0,
                    'is_active' => true,
                ])->getKey();
            })
            ->required();
    }

    /**
     * LC / PI / CI / PL numbers and dates.
     *
     * @return array<int, Component>
     */
    protected static function documentNumberFields(): array
    {
        return [
            TextInput::make('lc_number')
                ->label(__('LC Number'))
                ->maxLength(255),

            DatePicker::make('lc_date')
                ->label(__('LC Date')),

            TextInput::make('pi_number')
                ->label(__('PI Number'))
                ->infoTip(__('Leave empty — filled automatically the first time you click "Generate PI".'))
                ->maxLength(255),

            DatePicker::make('pi_date')
                ->label(__('PI Date')),

            TextInput::make('ci_number')
                ->label(__('CI Number'))
                ->infoTip(__('Leave empty — filled automatically the first time you click "Generate CI".'))
                ->maxLength(255),

            DatePicker::make('ci_date')
                ->label(__('CI Date')),

            TextInput::make('pl_number')
                ->label(__('PL Number'))
                ->infoTip(__('Leave empty — filled automatically the first time you click "Generate PL".'))
                ->maxLength(255),

            DatePicker::make('pl_date')
                ->label(__('PL Date')),
        ];
    }

    /**
     * Delivery terms, ports, payment method, freight and the printed-document texts.
     *
     * @return array<int, Component>
     */
    protected static function tradeDocumentFields(): array
    {
        return [
            TextInput::make('delivery_terms')
                ->label(__('Delivery Terms'))
                ->placeholder(__('e.g. FOB Ningbo, CFR Chattogram by Sea'))
                ->maxLength(255),

            TextInput::make('country_of_origin')
                ->label(__('Country of Origin'))
                ->maxLength(255),

            TextInput::make('port_of_loading')
                ->label(__('Port of Loading'))
                ->placeholder(__('e.g. Any Port From China'))
                ->maxLength(255),

            TextInput::make('port_of_discharge')
                ->label(__('Port of Discharge'))
                ->placeholder(__('e.g. Chattogram, Bangladesh'))
                ->maxLength(255),

            TextInput::make('payment_method_summary')
                ->label(__('Payment Method'))
                ->placeholder(__('e.g. 100% TT in advance, 100% LC at Sight'))
                ->maxLength(255),

            TextInput::make('freight_usd')
                ->label(__('Freight (USD)'))
                ->numeric()
                ->prefix('$')
                ->minValue(0)
                ->infoTip(__('International freight only, in USD — separate from the "Freight to Ctg" BDT cost below, which may include additional inland charges.')),

            TextInput::make('exchange_rate')
                ->label(__('Exchange Rate (BDT per USD)'))
                ->numeric()
                ->minValue(0)
                ->step('0.0001')
                ->infoTip(__('Informational only — does not change the BDT costs above.')),

            Textarea::make('terms_conditions')
                ->label(__('Payment Terms / Terms & Conditions'))
                ->rows(4)
                ->placeholder(__('Leave empty to use the default from Company Settings > Purchase Documents.'))
                ->columnSpanFull(),

            Textarea::make('pl_certification_note')
                ->label(__('Packing List Certification Note'))
                ->rows(3)
                ->placeholder(__('Leave empty to use the default from Company Settings > Purchase Documents.'))
                ->columnSpanFull(),
        ];
    }

    /**
     * Fields of the "create product" pop-up.
     *
     * @return array<int, Component>
     */
    protected static function productCreateForm(): array
    {
        return [
            TextInput::make('name')
                ->label(__('Product Name'))
                ->required()
                ->maxLength(255),

            Select::make('category_id')
                ->label(__('Category'))
                ->relationship('category', 'name', fn ($query) => $query->where('is_active', true))
                ->searchable()
                ->preload()
                ->createOptionForm([
                    TextInput::make('name')
                        ->label(__('Category Name'))
                        ->required()
                        ->maxLength(255),

                    Textarea::make('description')
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->createOptionUsing(function (array $data): int {
                    $slug = Str::slug($data['name']);
                    $originalSlug = $slug;
                    $suffix = 2;

                    while (Category::withTrashed()->where('slug', $slug)->exists()) {
                        $slug = "{$originalSlug}-{$suffix}";
                        $suffix++;
                    }

                    return Category::query()->create([
                        'name' => $data['name'],
                        'slug' => $slug,
                        'description' => $data['description'] ?? null,
                        'is_active' => true,
                    ])->getKey();
                })
                ->required(),

            TextInput::make('sku')
                ->label(__('SKU'))
                ->required()
                ->unique(Product::class, 'sku', modifyRuleUsing: CompanyScopedUnique::rule())
                ->maxLength(255),

            TextInput::make('barcode')
                ->label(__('Barcode'))
                ->unique(Product::class, 'barcode', modifyRuleUsing: CompanyScopedUnique::rule())
                ->maxLength(255),

            TextInput::make('brand')
                ->label(__('Brand'))
                ->maxLength(255),

            TextInput::make('unit')
                ->label(__('Unit'))
                ->default('pcs')
                ->required()
                ->maxLength(50),

            TextInput::make('hs_code')
                ->label(__('HS Code'))
                ->maxLength(50),

            TextInput::make('cost_price')
                ->label(__('Cost Price'))
                ->numeric()
                ->prefix('৳')
                ->default(0)
                ->minValue(0)
                ->required(),

            TextInput::make('sale_price')
                ->label(__('Sale Price'))
                ->numeric()
                ->prefix('৳')
                ->default(0)
                ->minValue(0)
                ->required(),

            TextInput::make('stock')
                ->label(__('Opening Stock'))
                ->integer()
                ->default(0)
                ->minValue(0)
                ->required(),
        ];
    }

    protected static function createProduct(array $data): int
    {
        $openingStock = (int) ($data['stock'] ?? 0);

        $product = Product::query()->create([
            'name' => $data['name'],
            'category_id' => $data['category_id'],
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'brand' => $data['brand'] ?? null,
            'unit' => $data['unit'] ?? 'pcs',
            'hs_code' => $data['hs_code'] ?? null,
            'cost_price' => $data['cost_price'] ?? 0,
            'sale_price' => $data['sale_price'] ?? 0,
            'price' => $data['sale_price'] ?? 0,
            'stock' => 0,
            'reorder_level' => 0,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        $product->setStockFromProductForm($openingStock);

        return $product->getKey();
    }

    protected static function customCostsRepeater(): Repeater
    {
        return Repeater::make('custom_costs')
            ->label(__('Custom Fields'))
            ->hidden(fn (Get $get): bool => blank($get('custom_costs')))
            ->table([
                TableColumn::make(__('Field Name')),
                TableColumn::make(__('Amount')),
            ])
            ->schema([
                TextInput::make('label')
                    ->label(__('Field Name'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('amount')
                    ->label(__('Amount'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0)
                    ->default(0)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotalsFromRepeater($get, $set)),
            ])
            ->columns(2)
            ->defaultItems(0)
            ->addable(false)
            ->reorderable(false)
            ->live()
            ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set))
            ->columnSpanFull();
    }

    protected static function productCostsRepeater(): Repeater
    {
        return Repeater::make('product_costs')
            ->label(__('Product cost lines'))
            ->table([
                TableColumn::make(__('Product')),
                TableColumn::make(__('Cost name')),
                TableColumn::make(__('Amount')),
            ])
            ->schema([
                Select::make('product_id')
                    ->label(__('Product'))
                    ->options(function (Get $get): array {
                        $productIds = collect($get('../../items') ?? [])
                            ->pluck('product_id')
                            ->filter()
                            ->unique()
                            ->all();

                        return Product::query()
                            ->whereIn('id', $productIds)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->searchable()
                    ->required(),

                TextInput::make('label')
                    ->label(__('Cost name'))
                    ->datalist(array_map(fn (string $label): string => __($label), Purchase::PRODUCT_COST_SUGGESTIONS))
                    ->required()
                    ->maxLength(255),

                TextInput::make('amount')
                    ->label(__('Amount'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0)
                    ->default(0)
                    ->required(),
            ])
            ->columns(3)
            ->defaultItems(0)
            ->addActionLabel(__('Add cost line'))
            ->reorderable(false)
            ->columnSpanFull();
    }

    /**
     * Column span of one field of a purchase line: full width on a phone, a
     * share of a 12-column row from the md breakpoint up.
     *
     * @return array<string, int|string>
     */
    protected static function itemSpan(int $columns): array
    {
        return ['default' => 'full', 'md' => $columns];
    }

    /**
     * "Add a product" search box: picking a result adds an item card and clears the box.
     */
    protected static function productSearchField(): Select
    {
        return Select::make('product_search')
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
            ->columnSpanFull();
    }

    /**
     * The product lines as cards (product, quantity, unit cost, subtotal, and the optional details folded away). The
     * product of a line is fixed once added; remove the line and add another to change it.
     */
    protected static function itemCardsRepeater(bool $withLandedCost = false): Repeater
    {
        return Repeater::make('items')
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
                    ->infoTip(__('Short and damaged pieces, HS code, FOB price and weights — all optional.'))
                    ->collapsible()
                    ->collapsed()
                    ->compact()
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema(self::itemDetailFields($withLandedCost)),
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
            ->columnSpanFull();
    }

    /**
     * The optional fields of one item card (folded under "More details").
     *
     * @return array<int, Component>
     */
    protected static function itemDetailFields(bool $withLandedCost = false): array
    {
        return [
            ...($withLandedCost ? [
                TextInput::make('allocated_cost')
                    ->label(__('Allocated Cost'))
                    ->numeric()
                    ->prefix('৳')
                    ->readOnly()
                    ->dehydrated(false),

                TextInput::make('landed_unit_cost')
                    ->label(__('Landed Unit Cost'))
                    ->numeric()
                    ->prefix('৳')
                    ->readOnly()
                    ->dehydrated(false),
            ] : []),

            TextInput::make('short_quantity')
                ->label(__('Short Qty'))
                ->integer()
                ->minValue(0)
                ->default(0)
                ->infoTip(__('Billed but not delivered.')),

            TextInput::make('damaged_quantity')
                ->label(__('Damaged Qty'))
                ->integer()
                ->minValue(0)
                ->default(0)
                ->infoTip(__('Delivered but not sellable.')),

            TextInput::make('hs_code')
                ->label(__('HS Code'))
                ->infoTip(__('Defaults from the product; override per purchase if needed.'))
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
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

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

    protected static function setItemSubtotal(Get $get, Set $set): void
    {
        $set('subtotal', (int) ($get('quantity') ?? 0) * (float) ($get('unit_cost') ?? 0));
    }

    protected static function setPurchaseTotalsFromRepeater(Get $get, Set $set): void
    {
        self::setPurchaseTotals($get, $set, '../../');
    }

    protected static function chinaToBdCostFields(): array
    {
        return collect(Purchase::CHINA_TO_BD_COST_FIELDS)
            ->map(fn (string $label, string $field): TextInput => TextInput::make($field)
                ->label($label)
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                ->default(0)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Get $get, Set $set) => self::setPurchaseTotals($get, $set)))
            ->all();
    }

    protected static function addCustomCostFieldAction(): Action
    {
        return Action::make('add_custom_cost_field')
            ->label(__('Add new field'))
            ->icon('heroicon-o-plus')
            ->modalHeading(__('Create custom cost field'))
            ->schema([
                TextInput::make('label')
                    ->label(__('Field Name'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('amount')
                    ->label(__('Amount'))
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0)
                    ->default(0)
                    ->required(),
            ])
            ->action(function (array $data, Get $get, Set $set): void {
                $customCosts = $get('custom_costs') ?? [];
                $customCosts[] = [
                    'label' => $data['label'],
                    'amount' => (float) ($data['amount'] ?? 0),
                ];

                $set('custom_costs', $customCosts);
                self::setPurchaseTotals($get, $set);
            });
    }

    protected static function setPurchaseTotals(Get $get, Set $set, string $prefix = ''): void
    {
        $items = $get($prefix.'items') ?? [];
        $subtotal = collect($items)
            ->sum(fn (array $item): float => (int) ($item['quantity'] ?? 0) * (float) ($item['unit_cost'] ?? 0));
        $chinaToBdCostTotal = collect(Purchase::CHINA_TO_BD_COST_FIELDS)
            ->keys()
            ->sum(fn (string $field): float => (float) ($get($prefix.$field) ?? 0));
        $customCostTotal = collect($get($prefix.'custom_costs') ?? [])
            ->sum(fn (array $cost): float => (float) ($cost['amount'] ?? 0));
        $landedCostTotal = $subtotal + $chinaToBdCostTotal + $customCostTotal;
        $total = max($subtotal + $chinaToBdCostTotal + $customCostTotal - (float) ($get($prefix.'discount') ?? 0) + (float) ($get($prefix.'vat') ?? 0), 0);
        $due = max($total - (float) ($get($prefix.'paid_amount') ?? 0), 0);

        $set($prefix.'subtotal', $subtotal);
        $set($prefix.'landed_cost_total', $landedCostTotal);
        $set($prefix.'total_amount', $total);
        $set($prefix.'due_amount', $due);
    }
}
