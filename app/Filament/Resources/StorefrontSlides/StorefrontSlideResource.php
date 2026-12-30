<?php

namespace App\Filament\Resources\StorefrontSlides;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSlides\Pages\CreateStorefrontSlide;
use App\Filament\Resources\StorefrontSlides\Pages\EditStorefrontSlide;
use App\Filament\Resources\StorefrontSlides\Pages\ListStorefrontSlides;
use App\Filament\Resources\StorefrontSlides\Pages\TrashedStorefrontSlides;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use App\Support\StorefrontThemeRegistry;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StorefrontSlideResource extends Resource
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;
    use TrashFollowsDelete;

    /**
     * Hero slide pictures keep their own size and shape (owner request 2026-12-20): no crop ratio is forced and
     * no banner size is imposed. Only a picture larger than 4K on its longest edge is scaled down (shape kept),
     * so a full-width banner stays sharp on wide screens.
     */
    public const SLIDE_IMAGE_MAX_EDGE = 3840;

    protected static ?string $model = StorefrontSlide::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'heading';

    public static function getNavigationLabel(): string
    {
        return __('Hero Slides');
    }

    public static function getModelLabel(): string
    {
        return __('Hero slide');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hero Slides');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Slide'))
                ->icon('heroicon-o-photo')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    Select::make('company_id')
                        ->label(__('Company'))
                        ->relationship('company', 'name', modifyQueryUsing: fn ($query) => CompanyMedia::constrainCompanyQuery($query))
                        ->rule(CompanyMedia::companyAccessRule())
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this slide.'))
                        ->searchable()
                        ->preload()
                        ->live(),
                    Select::make('storefront_setting_id')
                        ->label(__('Show on'))
                        ->options(fn (Get $get, ?StorefrontSlide $record): array => StorefrontSetting::siteChoicesFor(
                            (int) ($get('company_id') ?? $record?->company_id ?? app(CompanyContext::class)->id()) ?: null,
                        ))
                        ->rule(fn (Get $get, ?StorefrontSlide $record) => Rule::exists('storefront_settings', 'id')
                            ->where('company_id', (int) ($get('company_id') ?? $record?->company_id ?? app(CompanyContext::class)->id())))
                        ->placeholder(__('All sites'))
                        ->live()
                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                            // A banner is prepared for one site's theme and template, so follow the chosen site.
                            $site = $state ? StorefrontSetting::withoutGlobalScopes()->find($state) : null;

                            if ($site) {
                                $set('theme', $site->storefrontTheme());
                                $set('template', $site->homepageTemplate());
                            }
                        })
                        ->infoTip(__('Leave on "All sites" to show it on both the Blade storefront and the Next.js site, or pick one site to keep it off the other.')),
                    Select::make('theme')
                        ->label(__('Theme'))
                        ->options(StorefrontThemeRegistry::themeOptions())
                        ->default(fn (): string => static::activeTheme())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set, ?string $state): mixed => $set('template', array_key_first(StorefrontThemeRegistry::templateOptions($state))))
                        ->infoTip(__('The banner is only shown when this theme is active for the company. Match it to whichever theme you are preparing artwork for.')),
                    Select::make('template')
                        ->label(__('Homepage template'))
                        ->options(fn (Get $get): array => StorefrontThemeRegistry::templateOptions($get('theme')))
                        ->default(fn (): string => static::activeTemplate())
                        ->required()
                        ->live(),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true),
                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->numeric()
                        ->default(0)
                        ->minValue(0),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Images'))
                ->icon('heroicon-o-photo')
                ->infoTip(__('Any picture of any size or shape can be uploaded; there is no required ratio or pixel size. On the ZamZam websites (Next.js) a slide with no text on it (the small label above the heading, the heading and the subheading are empty) is always shown whole, across the full width of the banner, at the shape it was uploaded in. The sizes in the field tips are only a guide.'))
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    FileUpload::make('image')
                        ->label(__('Image (desktop)'))
                        ->infoTip(fn (Get $get): string => static::bannerHelperText($get('theme'), 'desktop'))
                        ->image()
                        ->maxSize(2048)
                        ->tap(static::browserImagePrecompression(self::SLIDE_IMAGE_MAX_EDGE))
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSlide $record): string => CompanyMedia::publicDirectory('storefront/slides', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->disabled(fn (Get $get, ?StorefrontSlide $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->imageEditorAspectRatios(fn (Get $get): array => [null, static::bannerAspectRatio($get('theme'), 'desktop')])
                        ->saveUploadedFileUsing(static::optimizeImageUpload(self::SLIDE_IMAGE_MAX_EDGE))
                        ->hintAction(static::selectFromMediaHubAction())
                        ->required(),
                    FileUpload::make('image_mobile')
                        ->label(__('Image (mobile)'))
                        ->infoTip(fn (Get $get): string => static::bannerHelperText($get('theme'), 'mobile'))
                        ->visible(fn (Get $get): bool => StorefrontThemeRegistry::bannerSpec($get('theme'))['mobile'] !== null)
                        ->image()
                        ->maxSize(2048)
                        ->tap(static::browserImagePrecompression(self::SLIDE_IMAGE_MAX_EDGE))
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSlide $record): string => CompanyMedia::publicDirectory('storefront/slides', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->disabled(fn (Get $get, ?StorefrontSlide $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->imageEditorAspectRatios(fn (Get $get): array => [null, static::bannerAspectRatio($get('theme'), 'mobile')])
                        ->saveUploadedFileUsing(static::optimizeImageUpload(self::SLIDE_IMAGE_MAX_EDGE))
                        ->hintAction(static::selectFromMediaHubAction()),
                    Toggle::make('fit_to_frame')
                        ->label(__('Fit to frame (never crop the image)'))
                        ->infoTip(__('On: the whole banner image is always shown, with a small strip of the banner background above/below if it is not the exact ratio — nothing is ever cut off. Off (default): the image fills the banner edge to edge and is cropped to fit.'))
                        ->default(false),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Content'))
                ->icon('heroicon-o-document-text')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('eyebrow')
                            ->label(__('Small label above the heading'))
                            ->maxLength(60)
                            ->infoTip(__('Optional text shown over the banner image (Next.js site). Leave all four text fields empty for a clean image banner.')),
                        'eyebrow',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('heading')
                            ->label(__('Heading'))
                            ->maxLength(255),
                        'heading',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('subheading')
                            ->label(__('Sub-heading'))
                            ->maxLength(255),
                        'subheading',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('cta_label')
                            ->label(__('Button label'))
                            ->maxLength(255)
                            ->infoTip(__('The button opens the banner link below (or the linked product).')),
                        'cta_label',
                    ),
                    TextInput::make('cta_url')
                        ->label(__('Banner link (optional)'))
                        ->url()
                        ->maxLength(255)
                        ->infoTip(__('Clicking the clean banner image opens this URL. Full URL or a relative path such as /products.')),
                    Select::make('product_id')
                        ->label(__('Link to product (optional)'))
                        ->infoTip(__('Clicking the slide image sends visitors to this product\'s page. The CTA URL above wins if both are set.'))
                        ->searchable()
                        ->options(function (Get $get, ?StorefrontSlide $record): array {
                            $companyId = $get('company_id') ?? $record?->company_id;

                            return $companyId
                                ? Product::withoutGlobalScopes()->withoutTrashed()->where('company_id', $companyId)->orderBy('name')->limit(100)->pluck('name', 'id')->all()
                                : [];
                        })
                        ->getSearchResultsUsing(function (string $search, Get $get, ?StorefrontSlide $record) {
                            $companyId = $get('company_id') ?? $record?->company_id;

                            return $companyId
                                ? Product::withoutGlobalScopes()->withoutTrashed()->where('company_id', $companyId)->where('name', 'like', "%{$search}%")->limit(50)->pluck('name', 'id')
                                : [];
                        })
                        ->getOptionLabelUsing(fn ($value): ?string => Product::withoutGlobalScopes()->find($value)?->name),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Schedule'))
                ->icon('heroicon-o-calendar-days')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    DateTimePicker::make('starts_at')
                        ->infoTip(__('Optional. Slide is hidden before this time.')),
                    DateTimePicker::make('ends_at')
                        ->infoTip(__('Optional. Slide is hidden after this time.')),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'storefrontSetting', 'product']))
            ->columns([
                ViewColumn::make('cover')
                    ->view('filament.storefront-slides.table-cover')
                    ->label(__('Image')),

                TextColumn::make('heading')
                    ->label(__('Slide'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->description(fn (StorefrontSlide $record): ?string => collect([$record->eyebrow, $record->subheading])->filter()->implode(' · ') ?: null),

                TextColumn::make('destination')
                    ->label(__('Opens'))
                    ->state(fn (StorefrontSlide $record): string => $record->cta_url
                        ?: ($record->product?->name ? __('Product').': '.$record->product->name : __('Image only')))
                    ->limit(40),

                TextColumn::make('show_on')
                    ->label(__('Site'))
                    ->badge()
                    ->state(fn (StorefrontSlide $record): string => $record->storefrontSetting?->siteTypeLabel() ?? __('All sites'))
                    ->description(fn (StorefrontSlide $record): ?string => $record->company?->name)
                    ->color(fn (StorefrontSlide $record): string => match (true) {
                        $record->storefront_setting_id === null => 'gray',
                        (bool) $record->storefrontSetting?->isNextjs() => 'success',
                        default => 'info',
                    }),

                TextColumn::make('theme')
                    ->label(__('Theme'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === null
                        ? __('Any theme')
                        : (StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::normalizeTheme($state)] ?? $state)),

                TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->sortable(),

                TextColumn::make('starts_at')
                    ->label(__('Starts at'))
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('ends_at')
                    ->label(__('Ends at'))
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.storefront-slides.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-slide-card-cell']),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No hero slides yet'))
            ->emptyStateDescription(__('Add a banner image to the storefront homepage.'));
    }

    /** The company selected in the header's active theme, or the built-in default when none is set yet. */
    protected static function activeTheme(): string
    {
        $companyId = app(CompanyContext::class)->id();

        $setting = $companyId
            ? StorefrontSetting::bladeFor($companyId)
            : null;

        return $setting?->storefrontTheme() ?? StorefrontThemeRegistry::BUILT_IN;
    }

    protected static function activeTemplate(): string
    {
        return StorefrontThemeRegistry::normalizeTemplate(static::activeTheme(), null);
    }

    protected static function bannerHelperText(?string $theme, string $slot): string
    {
        $spec = StorefrontThemeRegistry::bannerSpec($theme)[$slot] ?? null;

        return __($spec['note'] ?? 'Not used by this theme.');
    }

    protected static function bannerAspectRatio(?string $theme, string $slot): string
    {
        $spec = StorefrontThemeRegistry::bannerSpec($theme)[$slot] ?? null;

        if ($spec === null) {
            return '1:1';
        }

        [$width, $height] = [$spec['width'], $spec['height']];
        [$a, $b] = [$width, $height];

        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        $gcd = max(1, $a);

        return ($width / $gcd).':'.($height / $gcd);
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canEdit($record): bool
    {
        return Auth::user()?->canManageSettings() ?? false;
    }

    public static function canDelete($record): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontSlides::route('/'),
            'trash' => TrashedStorefrontSlides::route('/trash'),
            'create' => CreateStorefrontSlide::route('/create'),
            'edit' => EditStorefrontSlide::route('/{record}/edit'),
        ];
    }
}
