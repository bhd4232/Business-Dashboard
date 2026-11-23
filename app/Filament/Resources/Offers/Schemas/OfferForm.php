<?php

namespace App\Filament\Resources\Offers\Schemas;

use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Forms\Components\AttachedVideoPreview;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class OfferForm
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Offer'))
                ->icon('heroicon-o-gift')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    Select::make('company_id')
                        ->label(__('Company'))
                        ->relationship('company', 'name', modifyQueryUsing: fn ($query) => CompanyMedia::constrainCompanyQuery($query))
                        ->rule(CompanyMedia::companyAccessRule())
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this offer.'))
                        ->searchable()
                        ->preload()
                        ->live(),
                    Select::make('type')
                        ->label(__('Type'))
                        ->options(fn (): array => array_map(fn (string $label): string => __($label), Offer::TYPES))
                        ->default(Offer::TYPE_SINGLE)
                        ->required()
                        ->native(false)
                        ->live(),
                    Select::make('status')
                        ->label(__('Status'))
                        ->options(Lang::map(Offer::STATUSES))
                        ->default(Offer::STATUS_DRAFT)
                        ->required()
                        ->native(false)
                        ->infoTip(__('Only published offers are visible on the storefront.')),
                    TextInput::make('title')
                        ->label(__('Title'))
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (! $get('slug')) {
                                $set('slug', Offer::normalizeSlug($state));
                            }
                        })
                        ->maxLength(255),
                    BanglaCompanion::text('title'),
                    TextInput::make('slug')
                        ->label(__('Slug'))
                        ->required()
                        ->maxLength(120)
                        ->alphaDash()
                        ->unique(table: 'offers', column: 'slug', ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('company_id', $get('company_id')))
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                        ->infoTip(fn (Get $get): string => $get('type') === Offer::TYPE_COLLECTION
                            ? __('Only an identifier for this collection — it has no public page.')
                            : __('Used in the public URL: /offers/your-slug')),
                    ...BanglaCompanion::pair(
                        Textarea::make('short_description')
                            ->label(__('Short description'))
                            ->rows(2)
                            ->maxLength(500)
                            ->columnSpanFull(),
                        'short_description',
                    ),
                    FileUpload::make('cover_image')
                        ->label(__('Cover image'))
                        ->infoTip(__('Used as the landing page hero banner and social share image. Automatically compressed to WebP.'))
                        ->image()
                        ->maxSize(2048)
                        ->tap(static::browserImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?Offer $record): string => CompanyMedia::publicDirectory('offers', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->disabled(fn (Get $get, ?Offer $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->saveUploadedFileUsing(static::optimizeImageUpload())
                        ->hintAction(static::selectFromMediaHubAction())
                        ->columnSpanFull(),
                    AttachedVideoPreview::make('video_preview')
                        ->columnSpanFull(),
                    Toggle::make('online_payment_required')
                        ->visible(fn (Get $get): bool => $get('type') !== Offer::TYPE_COLLECTION)
                        ->label(__('Require full online payment'))
                        ->infoTip(__('When on, checkout for this offer requires the full amount paid online (no Cash on Delivery).'))
                        ->inline(false),
                ])->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Collection'))
                ->icon('heroicon-o-rectangle-stack')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('A curated product list for the Next.js storefront. It has no landing page or checkout of its own.'))
                ->schema([
                    Select::make('collection_kind')
                        ->label(__('Collection kind'))
                        ->options(fn (): array => array_map(fn (string $label): string => __($label), Offer::COLLECTION_KINDS))
                        ->native(false)
                        ->required()
                        ->live(),
                    DateTimePicker::make('starts_at')
                        ->label(__('Starts at'))
                        ->seconds(false)
                        ->infoTip(__('Leave empty to start immediately.')),
                    DateTimePicker::make('ends_at')
                        ->label(__('Ends at'))
                        ->seconds(false)
                        ->required(fn (Get $get): bool => $get('collection_kind') === Offer::KIND_FLASH_SALE)
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $starts = $get('starts_at');

                            if (filled($value) && filled($starts) && strtotime((string) $value) <= strtotime((string) $starts)) {
                                $fail(__('The end time must be after the start time.'));
                            }
                        })
                        ->infoTip(__('A Flash Sale needs an end time — it drives the countdown. The collection disappears automatically after this time.')),
                ])->columns(['default' => 1, 'md' => 3])
                ->visible(fn (Get $get): bool => $get('type') === Offer::TYPE_COLLECTION),

            Section::make(__('Components'))
                ->icon('heroicon-o-cube')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Combo offers: add every component product. Single offers: usually one row. Collections: add the products in display order.'))
                ->schema([
                    Repeater::make('items')
                        ->relationship()
                        ->label(__('Products'))
                        ->schema([
                            Select::make('product_id')
                                ->label(__('Product'))
                                ->relationship('product', 'name', fn ($query) => $query->where('is_active', true))
                                ->searchable()
                                ->live()
                                ->required()
                                ->afterStateUpdated(fn (Set $set) => $set('product_variant_id', null)),
                            Select::make('product_variant_id')
                                ->label(__('Variation'))
                                ->options(function (Get $get): array {
                                    $product = Product::query()->with('activeVariants')->find($get('product_id'));

                                    if (! $product?->has_variants) {
                                        return [];
                                    }

                                    return $product->activeVariants
                                        ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->getKey() => $variant->label()])
                                        ->all();
                                })
                                ->visible(fn (Get $get): bool => $get('../../type') !== Offer::TYPE_COLLECTION
                                    && (bool) Product::query()->whereKey($get('product_id'))->value('has_variants'))
                                ->live(),
                            TextInput::make('quantity')
                                ->label(__('Quantity'))
                                ->integer()
                                ->minValue(1)
                                ->default(1)
                                ->required()
                                ->visible(fn (Get $get): bool => $get('../../type') !== Offer::TYPE_COLLECTION)
                                ->live(onBlur: true),
                            TextInput::make('deal_price')
                                ->label(__('Deal price'))
                                ->numeric()
                                ->prefix('৳')
                                ->minValue(0)
                                ->visible(fn (Get $get): bool => $get('../../type') === Offer::TYPE_COLLECTION)
                                ->infoTip(__('Optional. Shown instead of the normal price while this collection is live.')),
                        ])
                        ->columns(['default' => 1, 'md' => 3])
                        ->defaultItems(1)
                        ->addActionLabel(__('Add product'))
                        ->reorderable()
                        ->orderColumn('sort_order')
                        ->live()
                        ->columnSpanFull(),
                ]),

            Section::make(__('Pricing'))
                ->icon('heroicon-o-banknotes')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') !== Offer::TYPE_COLLECTION)
                ->schema([
                    Select::make('price_mode')
                        ->label(__('Price mode'))
                        ->options(Lang::map(Offer::PRICE_MODES))
                        ->default(Offer::PRICE_MODE_AUTO_SUM)
                        ->required()
                        ->native(false)
                        ->live(),
                    TextInput::make('manual_price')
                        ->label(__('Manual price'))
                        ->numeric()
                        ->prefix('৳')
                        ->minValue(0)
                        ->visible(fn (Get $get): bool => $get('price_mode') === Offer::PRICE_MODE_MANUAL)
                        ->required(fn (Get $get): bool => $get('price_mode') === Offer::PRICE_MODE_MANUAL)
                        ->live(onBlur: true),
                    Select::make('discount_type')
                        ->label(__('Discount type'))
                        ->options(Lang::map(Offer::DISCOUNT_TYPES))
                        ->native(false)
                        ->placeholder(__('No discount'))
                        ->live(),
                    TextInput::make('discount_value')
                        ->label(__('Discount value'))
                        ->numeric()
                        ->minValue(0)
                        ->visible(fn (Get $get): bool => filled($get('discount_type')))
                        ->live(onBlur: true),
                    Placeholder::make('components_subtotal_preview')
                        ->label(__('Components subtotal'))
                        ->content(fn (Get $get): string => MoneyFormatter::screenCurrency(static::previewComponentsSubtotal($get))),
                    Placeholder::make('final_price_preview')
                        ->label(__('Final selling price (preview)'))
                        ->content(fn (Get $get): string => MoneyFormatter::screenCurrency(static::previewFinalPrice($get))),
                ])->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Landing page'))
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') !== Offer::TYPE_COLLECTION)
                ->infoTip(__('Sections shown top to bottom on the public landing page. The checkout form always appears fixed at the bottom, regardless of these sections. Use the "Generate with AI" button (after saving) to draft this automatically.'))
                ->schema([
                    Repeater::make('blocks')
                        ->label(__('Sections'))
                        ->schema([
                            Select::make('type')
                                ->label(__('Type'))
                                ->options(Lang::map(Offer::BLOCK_TYPES))
                                ->live()
                                ->required(),

                            TextInput::make('data.headline')
                                ->label(__('Headline'))
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => $get('type') === 'hero')
                                ->required(fn (Get $get): bool => $get('type') === 'hero'),
                            Textarea::make('data.subheadline')
                                ->label(__('Subheadline'))
                                ->rows(2)
                                ->maxLength(500)
                                ->visible(fn (Get $get): bool => $get('type') === 'hero'),
                            TextInput::make('data.cta_label')
                                ->label(__('Button text'))
                                ->maxLength(60)
                                ->default('এখনই অর্ডার করুন')
                                ->visible(fn (Get $get): bool => $get('type') === 'hero'),

                            // info-tip:keep (the whole content of this offer type: tells the staff there is nothing to configure)
                            Placeholder::make('product_gallery_note')
                                ->label('')
                                ->content('Automatically shows this offer\'s component product photos — nothing to configure here.')
                                ->visible(fn (Get $get): bool => $get('type') === 'product_gallery'),

                            TextInput::make('data.heading')
                                ->label(__('Heading'))
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => in_array($get('type'), ['usp_list', 'how_to_buy', 'faq', 'testimonials'], true)),

                            Repeater::make('data.items')
                                ->label(__('Points'))
                                ->schema([
                                    TextInput::make('icon')->maxLength(40)->default('check'),
                                    TextInput::make('text')->required()->maxLength(255),
                                ])
                                ->columns(2)
                                ->defaultItems(1)
                                ->addActionLabel(__('Add point'))
                                ->visible(fn (Get $get): bool => $get('type') === 'usp_list'),

                            Repeater::make('data.steps')
                                ->label(__('Steps'))
                                ->simple(TextInput::make('step')->required()->maxLength(255))
                                ->defaultItems(1)
                                ->addActionLabel(__('Add step'))
                                ->visible(fn (Get $get): bool => $get('type') === 'how_to_buy'),

                            Repeater::make('data.questions')
                                ->label(__('Questions'))
                                ->schema([
                                    TextInput::make('question')->required()->maxLength(255),
                                    Textarea::make('answer')->required()->rows(2)->maxLength(1000),
                                ])
                                ->defaultItems(1)
                                ->addActionLabel(__('Add question'))
                                ->visible(fn (Get $get): bool => $get('type') === 'faq'),

                            Select::make('data.review_ids')
                                ->label(__('Reviews to show (leave blank for auto top-rated)'))
                                ->multiple()
                                ->options(fn (Get $get, ?Offer $record): array => ProductReview::query()
                                    ->where('company_id', $get('../../company_id') ?: $record?->company_id)
                                    ->approved()
                                    ->with('product')
                                    ->latest()
                                    ->limit(100)
                                    ->get()
                                    ->mapWithKeys(fn (ProductReview $review): array => [
                                        $review->getKey() => "{$review->customer_name} ({$review->rating}★) — {$review->product?->name}",
                                    ])
                                    ->all())
                                ->visible(fn (Get $get): bool => $get('type') === 'testimonials'),

                            RichEditor::make('data.html')
                                ->label(__('Content'))
                                ->visible(fn (Get $get): bool => $get('type') === 'rich_text'),
                        ])
                        ->columns(1)
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => Lang::map(Offer::BLOCK_TYPES)[$state['type'] ?? ''] ?? null)
                        ->addActionLabel(__('Add section'))
                        ->defaultItems(0)
                        ->columnSpanFull(),
                ]),

            Section::make(__('SEO'))
                ->icon('heroicon-o-magnifying-glass')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('type') !== Offer::TYPE_COLLECTION)
                ->schema([
                    TextInput::make('meta_title')
                        ->label(__('Meta title'))
                        ->maxLength(70),
                    Textarea::make('meta_description')
                        ->label(__('Meta description'))
                        ->rows(3)
                        ->maxLength(160)
                        ->columnSpanFull(),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    /** Kept in sync with OfferPricingService::componentsSubtotal() — pure preview over unsaved form state, so it can't call the service directly. */
    public static function previewComponentsSubtotal(Get $get): float
    {
        return collect($get('items') ?? [])->sum(function (array $item): float {
            if (blank($item['product_id'] ?? null)) {
                return 0.0;
            }

            $quantity = max(1, (int) ($item['quantity'] ?? 1));

            if (filled($item['product_variant_id'] ?? null)) {
                $variant = ProductVariant::query()->find($item['product_variant_id']);

                if ($variant) {
                    return $variant->effectiveSalePrice() * $quantity;
                }
            }

            $product = Product::query()->find($item['product_id']);

            return $product ? (float) $product->selling_price * $quantity : 0.0;
        });
    }

    /** Kept in sync with OfferPricingService::finalPrice(). */
    public static function previewFinalPrice(Get $get): float
    {
        $base = $get('price_mode') === Offer::PRICE_MODE_MANUAL && filled($get('manual_price'))
            ? (float) $get('manual_price')
            : self::previewComponentsSubtotal($get);

        $discountType = $get('discount_type');
        $discountValue = (float) ($get('discount_value') ?? 0);

        if ($discountType === Offer::DISCOUNT_PERCENT && $discountValue) {
            $base -= $base * ($discountValue / 100);
        } elseif ($discountType === Offer::DISCOUNT_FLAT && $discountValue) {
            $base -= $discountValue;
        }

        return max(0, round($base, 2));
    }
}
