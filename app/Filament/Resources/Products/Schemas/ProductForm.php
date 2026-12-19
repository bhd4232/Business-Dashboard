<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Forms\Components\AttachedVideoPreview;
use App\Filament\Forms\DescriptionEditor;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\CompanyMedia;
use App\Support\CompanyScopedUnique;
use App\Support\Lang;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ProductForm
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Basic Information'))
                    ->icon('heroicon-o-cube')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        ...BanglaCompanion::pair(
                            TextInput::make('name')
                                ->label(__('Product Name'))
                                ->required()
                                ->maxLength(255),
                            'name',
                        ),

                        Select::make('category_id')
                            ->label(__('Category'))
                            ->relationship('category', 'name')
                            ->searchable()
                            ->createOptionForm(self::categoryCreateOptionForm())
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
                                    'image' => $data['image'] ?? null,
                                    'icon' => $data['icon'] ?? null,
                                    'is_active' => $data['is_active'] ?? true,
                                ])->getKey();
                            })
                            ->required(),

                        TextInput::make('sku')
                            ->label(__('SKU'))
                            ->required()
                            ->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                            ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')]),

                        TextInput::make('barcode')
                            ->label(__('Barcode'))
                            ->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                            ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                            ->maxLength(255),

                        TextInput::make('brand')
                            ->label(__('Brand'))
                            ->maxLength(255),

                        TextInput::make('hs_code')
                            ->label(__('HS Code'))
                            ->infoTip(__('Customs classification code. Defaults the HS Code column on the Purchase items table and prints on the PI/CI/Packing List.'))
                            ->maxLength(50),

                        TextInput::make('unit')
                            ->label(__('Unit'))
                            ->default('pcs')
                            ->required()
                            ->maxLength(50),

                        Select::make('supplier_id')
                            ->label(__('Main supplier'))
                            ->relationship('supplier', 'name', fn ($query) => $query->where('is_active', true))
                            ->searchable(['name', 'phone', 'company_name'])
                            ->preload()
                            ->infoTip(__('The supplier this product is bought from. Its goods count in that supplier\'s account.')),

                        TextInput::make('pcs_per_carton')
                            ->label(__('Pcs per carton'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->infoTip(__('Fills the carton size when goods are received.')),

                        TextInput::make('weight_kg')
                            ->label(__('Weight (kg)'))
                            ->numeric()
                            ->minValue(0)
                            ->step('0.001')
                            ->suffix(__('kg'))
                            ->infoTip(__('Shown on the invoice weight column and used for courier weight.')),

                        Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),

                        Select::make('status')
                            ->label(__('Status'))
                            ->options(Lang::map(Product::STATUSES))
                            ->default(Product::STATUS_AVAILABLE)
                            ->required(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->persistCollapsed(),

                Section::make(__('Pricing and Stock'))
                    ->icon('heroicon-o-banknotes')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('cost_price')
                            ->label(__('Cost Price'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->visible(fn (): bool => User::currentCanSeeCostPrice()),

                        TextInput::make('sale_price')
                            ->label(__('Sale Price'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->required(),

                        TextInput::make('reseller_wholesale_rate')
                            ->label(__('Reseller wholesale rate'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->visible(fn ($get): bool => ! $get('has_variants') && ResellerResource::resellerModuleEnabledForCurrentContext())
                            ->infoTip(__('The rate the reseller pays the store for one unit, before the company\'s reseller cost per unit is added. Leave empty to use the lowest wholesale tier price.')),

                        TextInput::make('reseller_suggested_price')
                            ->label(__('Suggested selling price for resellers'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->visible(fn ($get): bool => ! $get('has_variants') && ResellerResource::resellerModuleEnabledForCurrentContext())
                            ->infoTip(__('The market price resellers see for this product. Their customers pay it unless the reseller sets their own price, which can be anything at or above what the reseller pays. Leave empty to suggest the Sale Price.')),

                        TextInput::make('stock')
                            ->label(__('Stock Quantity'))
                            ->integer()
                            ->default(0)
                            ->minValue(0)
                            ->required(fn ($get): bool => ! $get('has_variants'))
                            ->disabled(fn ($get): bool => (bool) $get('has_variants'))
                            ->dehydrated(fn ($get): bool => ! $get('has_variants'))
                            ->infoTip(fn (?Product $record): string => $record?->stock_pool_id
                                ? __('This product\'s stock is shared with a linked product in another company (Inventory > Shared Stock Pools) — selling either one updates this same live number.')
                                : __('Saving this value creates an opening or adjustment stock movement. When variations are enabled, stock is tracked per variation and this field becomes the automatic sum of variation stock.')),

                        TextInput::make('reorder_level')
                            ->label(__('Reorder Level'))
                            ->numeric()
                            ->default(0)
                            ->minValue(0)
                            ->required(),

                        TextInput::make('vat_rate')
                            ->label(__('VAT Rate'))
                            ->numeric()
                            ->suffix('%')
                            ->default(0)
                            ->minValue(0)
                            ->maxValue(100)
                            ->required(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->persistCollapsed(),

                Section::make(__('Wholesale (B2B)'))
                    ->icon('heroicon-o-building-storefront')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->infoTip(__('Optional storefront wholesale rules. Leave empty for normal retail behavior.'))
                    ->schema([
                        Toggle::make('is_preorder')
                            ->label(__('Allow pre-order'))
                            ->default(false)
                            ->live()
                            ->infoTip(__('Customers can order beyond current stock. Quantities above stock require an online advance payment and cash on delivery is not offered for them.')),
                        TextInput::make('preorder_advance_percent')
                            ->label(__('Pre-order advance (%)'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->visible(fn ($get): bool => (bool) $get('is_preorder'))
                            ->infoTip(__('Percentage of the pre-order line payable online at checkout. Empty means full payment (100%).')),
                        TextInput::make('moq')
                            ->label(__('Minimum order quantity (MOQ)'))
                            ->integer()
                            ->minValue(1)
                            ->infoTip(__('Storefront customers cannot order fewer than this quantity. Leave empty for no minimum.')),
                        Repeater::make('tier_prices')
                            ->label(__('Tiered prices'))
                            ->schema([
                                TextInput::make('min_qty')
                                    ->label(__('From quantity'))
                                    ->integer()
                                    ->minValue(1)
                                    ->required(),
                                TextInput::make('price')
                                    ->label(__('Unit price'))
                                    ->numeric()
                                    ->prefix('৳')
                                    ->minValue(0)
                                    ->required(),
                            ])
                            ->columns(2)
                            ->addActionLabel(__('Add price tier'))
                            ->defaultItems(0)
                            ->infoTip(__('Per-unit price when the ordered quantity reaches each tier. Overrides the sale price at those quantities on the storefront. Does not apply to variation prices.'))
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->persistCollapsed(),

                Section::make(__('Product Images'))
                    ->icon('heroicon-o-photo')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('image')
                            ->label(__('Featured Image'))
                            ->infoTip(__('Main image shown in product lists and as the default on the product page. Recommended: square, at least 800x800px. Automatically compressed to WebP on upload.'))
                            ->image()
                            ->maxSize(2048)
                            ->tap(static::browserImagePrecompression())
                            ->disk(fn (): string => CompanyMedia::publicDiskName())
                            ->directory(fn ($record): string => CompanyMedia::publicDirectory('products', $record))
                            ->fetchFileInformation(false)
                            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->disabled(fn ($record): bool => ! CompanyMedia::canResolve($record))
                            ->imageEditor()
                            ->saveUploadedFileUsing(static::optimizeImageUpload())
                            ->hintAction(static::selectFromMediaHubAction())
                            ->downloadable()
                            ->openable(),
                        FileUpload::make('gallery_images')
                            ->label(__('Gallery Images'))
                            ->infoTip(__('Additional product photos shown as a gallery on the product page. Drag to reorder. Automatically compressed to WebP on upload.'))
                            ->image()
                            ->multiple()
                            ->reorderable()
                            ->maxSize(2048)
                            ->tap(static::browserImagePrecompression())
                            ->maxFiles(10)
                            ->disk(fn (): string => CompanyMedia::publicDiskName())
                            ->directory(fn ($record): string => CompanyMedia::publicDirectory('products/gallery', $record))
                            ->fetchFileInformation(false)
                            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->disabled(fn ($record): bool => ! CompanyMedia::canResolve($record))
                            ->imageEditor()
                            ->saveUploadedFileUsing(static::optimizeImageUpload())
                            ->hintAction(static::selectFromMediaHubAction())
                            ->downloadable()
                            ->openable(),
                        AttachedVideoPreview::make('video_preview')
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->persistCollapsed(),

                Section::make(__('Variations'))
                    ->icon('heroicon-o-swatch')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->infoTip(__('Enable for products that come in multiple options (size, color, model). Each variation has its own SKU, price, stock, and images — like WooCommerce variable products.'))
                    ->schema([
                        Toggle::make('has_variants')
                            ->label(__('This product has variations'))
                            ->live()
                            ->default(false),
                        Repeater::make('variants')
                            ->relationship('variants')
                            ->visible(fn ($get): bool => (bool) $get('has_variants'))
                            ->schema([
                                KeyValue::make('options')
                                    ->label(__('Options'))
                                    ->keyLabel('Attribute (e.g. Size, Color)')
                                    ->valueLabel('Value (e.g. M, Red)')
                                    ->required()
                                    ->columnSpanFull(),
                                TextInput::make('translations.label.bn')
                                    ->label(__('Bangla name of this variation'))
                                    ->maxLength(160)
                                    ->placeholder(__('Size: M / Colour: Red'))
                                    ->infoTip(__('Shown on the website when the visitor reads Bangla. Write it in Bangla, for example the Bangla of "Size: M / Colour: Red". Leave blank to show the options as typed above.'))
                                    ->columnSpanFull(),
                                TextInput::make('sku')
                                    ->label(__('Variation SKU'))
                                    ->maxLength(100),
                                TextInput::make('sale_price')
                                    ->label(__('Sale Price'))
                                    ->numeric()
                                    ->prefix('৳')
                                    ->minValue(0)
                                    ->infoTip(__('Leave empty to use the product sale price.')),
                                TextInput::make('reseller_wholesale_rate')
                                    ->label(__('Reseller wholesale rate'))
                                    ->numeric()
                                    ->prefix('৳')
                                    ->minValue(0)
                                    ->visible(fn (): bool => ResellerResource::resellerModuleEnabledForCurrentContext())
                                    ->infoTip(__('The rate the reseller pays the store for this variation, before the company\'s reseller cost per unit is added. Leave empty to use the variation Sale Price.')),

                                TextInput::make('reseller_suggested_price')
                                    ->label(__('Suggested selling price for resellers'))
                                    ->numeric()
                                    ->prefix('৳')
                                    ->minValue(0)
                                    ->visible(fn (): bool => ResellerResource::resellerModuleEnabledForCurrentContext())
                                    ->infoTip(__('The market price resellers see for this variation. Their customers pay it unless the reseller sets their own price, which can be anything at or above what the reseller pays (the Sale Price above plus the reseller cost per unit). Leave empty and the reseller must set a price before it can be sold.')),
                                TextInput::make('cost_price')
                                    ->label(__('Cost Price'))
                                    ->numeric()
                                    ->prefix('৳')
                                    ->minValue(0)
                                    ->visible(fn (): bool => User::currentCanSeeCostPrice()),
                                TextInput::make('stock')
                                    ->label(__('Stock'))
                                    ->integer()
                                    ->default(0)
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('weight_kg')
                                    ->label(__('Variation weight (kg)'))
                                    ->numeric()
                                    ->minValue(0)
                                    ->step('0.001')
                                    ->suffix(__('kg'))
                                    ->infoTip(__('Leave empty to use the product weight.')),
                                Toggle::make('is_active')
                                    ->label(__('Active'))
                                    ->default(true),
                                FileUpload::make('images')
                                    ->label(__('Variation Images'))
                                    ->infoTip(__('Shown when this variation is selected on the storefront.'))
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->maxSize(2048)
                                    ->tap(static::browserImagePrecompression())
                                    ->maxFiles(6)
                                    ->disk(fn (): string => CompanyMedia::publicDiskName())
                                    ->directory(fn ($record): string => CompanyMedia::publicDirectory('products/variants', $record))
                                    ->fetchFileInformation(false)
                                    ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                                    ->disabled(fn ($record): bool => ! CompanyMedia::canResolve($record))
                                    ->imageEditor()
                                    ->saveUploadedFileUsing(static::optimizeImageUpload())
                                    ->hintAction(static::selectFromMediaHubAction())
                                    ->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => collect($state['options'] ?? [])->map(fn ($v, $k) => "$k: $v")->implode(' / ') ?: null)
                            ->addActionLabel(__('Add variation'))
                            ->defaultItems(0),
                    ])
                    ->collapsible()
                    ->persistCollapsed(),

                Section::make(__('Description'))
                    ->icon('heroicon-o-pencil-square')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->columnSpanFull()
                    ->schema([
                        ...DescriptionEditor::pair(
                            RichEditor::make('description')
                                ->label(__('Description'))
                                ->required(false)
                                ->fileAttachmentsDisk(fn (): string => CompanyMedia::publicDiskName())
                                ->fileAttachmentsDirectory(fn ($record): string => CompanyMedia::publicDirectory('products/description', $record))
                                ->columnSpanFull(),
                            'description',
                        ),
                    ])
                    ->collapsible()
                    ->persistCollapsed(),

                // Listing facts, specification table, downloads and SEO text for the Next.js website.
                ...ProductWebsiteSections::sections(),
            ]);
    }

    public static function categoryCreateOptionForm(): array
    {
        return [
            ...BanglaCompanion::pair(
                TextInput::make('name')
                    ->label(__('Category Name'))
                    ->required()
                    ->maxLength(255),
                'name',
            ),
            ...BanglaCompanion::pair(
                Textarea::make('description')
                    ->rows(3)
                    ->columnSpanFull(),
                'description',
            ),
            ...CategoryForm::mediaFields(),
            Toggle::make('is_active')
                ->label(__('Active'))
                ->default(true),
        ];
    }
}
