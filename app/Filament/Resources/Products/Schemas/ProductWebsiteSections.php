<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Forms\BanglaCompanion;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Support\CompanyMedia;
use App\Support\CompanyScopedUnique;
use App\Support\Lang;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * What the Next.js website shows about a product beyond its name, price and photos (Noor Solar move, step 3): the
 * listing facts, the specification table, the downloadable files and the SEO text. Every text has a Bangla version
 * under it (BanglaCompanion), so each language is written on its own.
 */
class ProductWebsiteSections
{
    /** The file types a visitor may be given as a download (checked on upload by their real type, not the name). */
    public const DOCUMENT_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /** @return array<int, Section> */
    public static function sections(): array
    {
        return [self::listing(), self::specifications(), self::downloads(), self::seo()];
    }

    public static function listing(): Section
    {
        return Section::make(__('Website listing'))
            ->icon('heroicon-o-globe-alt')
            ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
            ->columnSpanFull()
            ->infoTip(__('What the Next.js website shows about this product besides its name, price and photos. The stock, the price and the name stay where they are.'))
            ->schema([
                // The product page's address (/product/<slug>). Filled from the name when the product is first saved and
                // never changed by a rename; shown here so staff can see it and, carefully, correct it (2026-12-18).
                TextInput::make('slug')
                    ->label(__('Web address (slug)'))
                    ->maxLength(191)
                    ->regex('/^[A-Za-z0-9-]+$/')
                    ->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                    ->validationMessages([
                        'unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.'),
                        'regex' => __('Use English letters, numbers and hyphens only.'),
                    ])
                    ->placeholder(__('Made from the name when saved'))
                    ->infoTip(__('The product page\'s address on the website, for example /product/rechargeable-fan. It is made from the name the first time the product is saved and does not change when the name changes; a second product with the same name gets -2, -3 at the end. Changing it breaks old links and Google results to this product unless a redirect from the old address is added on the website.'))
                    ->columnSpanFull(),
                TextInput::make('model_number')
                    ->label(__('Model number'))
                    ->maxLength(120)
                    ->infoTip(__('The maker\'s model or part number. It is shown on the product page and a visitor can search for it.')),
                Select::make('availability_mode')
                    ->label(__('Availability on the website'))
                    ->options(Lang::map(Product::AVAILABILITY_MODES))
                    ->default(Product::AVAILABILITY_AUTO)
                    ->required()
                    ->native(false)
                    ->infoTip(__('Follow the stock: the product shows while it has stock or is open for pre-order. In stock, Incoming, On request and Out of stock are your own label: the product stays on the website with no stock and shows that label. The label does not change the stock or what the checkout allows.')),
                ...BanglaCompanion::pair(
                    Textarea::make('short_description')
                        ->label(__('Short description'))
                        ->rows(2)
                        ->maxLength(500)
                        ->infoTip(__('One or two lines shown on the product card under the name.'))
                        ->columnSpanFull(),
                    'short_description',
                ),
                ...BanglaCompanion::pair(
                    TextInput::make('lead_time')
                        ->label(__('Lead time'))
                        ->maxLength(191)
                        ->infoTip(__('How long delivery takes after an order, for example "7-10 days". Shown on the product page.'))
                        ->columnSpanFull(),
                    'lead_time',
                ),
                ...BanglaCompanion::pair(
                    TextInput::make('moq_text')
                        ->label(__('Minimum order (text for the website)'))
                        ->maxLength(191)
                        ->infoTip(__('The minimum order as the website prints it, for example "31 pcs (1 Pallet)". It is only text: the number the cart enforces is "Minimum order quantity (MOQ)" in the Wholesale (B2B) section. Leave empty and the website uses its own wording.'))
                        ->columnSpanFull(),
                    'moq_text',
                ),
                Toggle::make('show_price')
                    ->label(__('Show the price on the website'))
                    ->default(true)
                    ->infoTip(__('Turn off to keep every price of this product off the website. The product then cannot be bought through the cart: the visitor asks for a quotation instead. The prices stay in the ERP.')),
            ])
            ->columns(2)
            ->collapsible()
            ->persistCollapsed();
    }

    public static function specifications(): Section
    {
        return Section::make(__('Specifications'))
            ->icon('heroicon-o-table-cells')
            ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
            ->columnSpanFull()
            ->infoTip(__('The specification table of the product page, one row for each fact, for example "Rated power" and "550 W". Drag the rows to change their order.'))
            ->schema([
                Repeater::make('specs')
                    ->hiddenLabel()
                    ->relationship('specs')
                    ->schema([
                        ...BanglaCompanion::pair(
                            TextInput::make('label')
                                ->label(__('Specification'))
                                ->required()
                                ->maxLength(191)
                                ->columnSpanFull(),
                            'label',
                        ),
                        ...BanglaCompanion::pair(
                            TextInput::make('value')
                                ->label(__('Value'))
                                ->required()
                                ->maxLength(500)
                                ->columnSpanFull(),
                            'value',
                        ),
                    ])
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => filled($state['label'] ?? null) ? trim(($state['label'] ?? '').': '.($state['value'] ?? ''), ': ') : null)
                    ->addActionLabel(__('Add a specification'))
                    ->defaultItems(0),
            ])
            ->collapsible()
            ->collapsed()
            ->persistCollapsed();
    }

    public static function downloads(): Section
    {
        return Section::make(__('Downloads'))
            ->icon('heroicon-o-arrow-down-tray')
            ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
            ->columnSpanFull()
            ->infoTip(__('Files a visitor can download from the product page: the datasheet, the manual, the warranty card, a certificate, a test report or a packing sheet. They are public: anyone with the link can open them.'))
            ->schema([
                Repeater::make('documents')
                    ->hiddenLabel()
                    ->relationship('documents')
                    ->schema([
                        Select::make('kind')
                            ->label(__('Type'))
                            ->options(Lang::map(ProductDocument::KINDS))
                            ->default(ProductDocument::KIND_DATASHEET)
                            ->required()
                            ->native(false),
                        FileUpload::make('path')
                            ->label(__('File'))
                            ->required()
                            ->acceptedFileTypes(self::DOCUMENT_TYPES)
                            ->maxSize(10240)
                            ->disk(fn (): string => CompanyMedia::publicDiskName())
                            ->directory(fn ($record): string => CompanyMedia::publicDirectory('products/documents', $record))
                            ->fetchFileInformation(false)
                            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                            ->disabled(fn ($record): bool => ! CompanyMedia::canResolve($record))
                            ->infoTip(__('PDF, Word, Excel, ZIP or a picture, up to 10 MB.'))
                            ->downloadable()
                            ->openable(),
                        ...BanglaCompanion::pair(
                            TextInput::make('title')
                                ->label(__('Link text'))
                                ->maxLength(191)
                                ->infoTip(__('What the download link says. Left empty, the website uses the name of the type, for example "Datasheet".'))
                                ->columnSpanFull(),
                            'title',
                        ),
                    ])
                    ->columns(2)
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => filled($state['kind'] ?? null) ? __(ProductDocument::KINDS[$state['kind']] ?? 'Other') : null)
                    ->addActionLabel(__('Add a file'))
                    ->defaultItems(0),
            ])
            ->collapsible()
            ->collapsed()
            ->persistCollapsed();
    }

    public static function seo(): Section
    {
        return Section::make(__('Search engine text'))
            ->icon('heroicon-o-magnifying-glass')
            ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
            ->columnSpanFull()
            ->infoTip(__('The title and description search engines show for this product page. Left empty, the website uses the product name and the start of the description.'))
            ->schema([
                ...BanglaCompanion::pair(
                    TextInput::make('meta_title')
                        ->label(__('Page title'))
                        ->maxLength(191)
                        ->columnSpanFull(),
                    'meta_title',
                ),
                ...BanglaCompanion::pair(
                    Textarea::make('meta_description')
                        ->label(__('Page description'))
                        ->rows(3)
                        ->maxLength(320)
                        ->columnSpanFull(),
                    'meta_description',
                ),
            ])
            ->collapsible()
            ->collapsed()
            ->persistCollapsed();
    }
}
