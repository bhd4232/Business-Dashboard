<?php

namespace App\Filament\Resources\StorefrontSettings;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontSettings\Pages\CreateStorefrontSetting;
use App\Filament\Resources\StorefrontSettings\Pages\EditStorefrontSetting;
use App\Filament\Resources\StorefrontSettings\Pages\ListStorefrontSettings;
use App\Filament\Resources\StorefrontSettings\Schemas\LogoColoursAction;
use App\Filament\Resources\StorefrontSettings\Schemas\NextjsContentSections;
use App\Filament\Resources\StorefrontSettings\Schemas\NextjsDesignSections;
use App\Models\Category;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Models\Product;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Services\ContentTranslationService;
use App\Services\Translation\TranslationEngine;
use App\Services\Translation\TranslationSettings;
use App\Support\CompanyMedia;
use App\Support\InfoTip;
use App\Support\Lang;
use App\Support\StorefrontSiteDesign;
use App\Support\StorefrontThemeRegistry;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Throwable;

class StorefrontSettingResource extends Resource
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    protected static ?string $model = StorefrontSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'company.name';

    public static function getNavigationLabel(): string
    {
        return __('Site Theme');
    }

    public static function getModelLabel(): string
    {
        return __('Storefront setting');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Storefront Settings');
    }

    public static function form(Schema $schema): Schema
    {
        $components = [
            Section::make(__('Storefront Publishing'))
                ->columnSpanFull()
                ->infoTip(__('Connect a company to its public storefront and control whether it is visible.'))
                ->schema([
                    Select::make('site_type')
                        ->label(__('Site'))
                        ->options(fn (): array => collect(StorefrontSetting::SITE_TYPES)->map(fn (string $label): string => __($label))->all())
                        ->default(StorefrontSetting::SITE_BLADE)
                        ->required()
                        ->live()
                        // A row never changes what it is; to switch, create the other site.
                        ->disabled(fn (string $operation): bool => $operation === 'edit')
                        ->dehydrated(fn (string $operation): bool => $operation === 'create')
                        ->infoTip(__('Each site has its own storefront settings. The Blade storefront is the reseller store; the Next.js site is the main storefront. A company has at most one of each.')),
                    Toggle::make('copy_from_blade')
                        ->label(__('Start from a copy of the Blade storefront settings'))
                        ->infoTip(__('The new Next.js site begins with the same colours, content, checkout rules and integrations as the Blade storefront, then you customise it on its own. Turn off to start from blank defaults.'))
                        ->default(true)
                        ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && $get('site_type') === StorefrontSetting::SITE_NEXTJS)
                        ->dehydrated(),
                    Select::make('company_id')
                        ->relationship('company', 'name', modifyQueryUsing: fn ($query) => CompanyMedia::constrainCompanyQuery($query))
                        ->rule(CompanyMedia::companyAccessRule())
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this storefront.'))
                        ->searchable()
                        ->preload()
                        ->unique(
                            table: 'storefront_settings',
                            column: 'company_id',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('site_type', $get('site_type') ?: StorefrontSetting::SITE_BLADE),
                        )
                        ->validationMessages(['unique' => __('This company already has this kind of site.')])
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?int $state): void {
                            $company = $state ? Company::withoutGlobalScopes()->find($state) : null;

                            $set('company_domain', $company?->domain);
                            $set('company_domain_verified', (bool) $company?->domain_verified);
                        }),
                    Toggle::make('is_published')
                        ->label(__('Published'))
                        ->default(false)
                        ->infoTip(__('Unpublished storefronts return a 404 on public domain routes.')),
                    Toggle::make('customer_accounts_enabled')
                        ->label(__('Enable customer login & registration'))
                        ->default(true)
                        ->infoTip(__('Turn off to hide login/register and fall back to guest phone-number order lookup only.')),
                    Toggle::make('guest_reviews_enabled')
                        ->label(__('Visitors can review products without an account'))
                        ->default(false)
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS)
                        ->infoTip(__('Off by default. Turn on to let a visitor who is not a customer send a product review through the website. Every review still waits for your approval under Reviews before it is shown.')),
                    Toggle::make('stock_out_on_request')
                        ->label(__('Show sold-out products as "On request"'))
                        ->default(false)
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS)
                        ->infoTip(__('Off by default: a product that follows the stock is hidden from the website when its stock runs out. Turn on for a site that sells by quotation: the product stays on the website with the label "On request" and a visitor can still ask for a quote. It cannot be added to the cart while it has no stock.')),
                    TextInput::make('quote_alert_emails')
                        ->label(__('Email addresses told about a new quotation request'))
                        ->maxLength(500)
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $parts = preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

                            if (count($parts) > StorefrontSetting::MAX_QUOTE_ALERT_EMAILS) {
                                $fail(__('Write at most :count email addresses.', ['count' => StorefrontSetting::MAX_QUOTE_ALERT_EMAILS]));

                                return;
                            }

                            foreach ($parts as $address) {
                                if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                                    $fail(__(':address is not an email address.', ['address' => $address]));

                                    return;
                                }
                            }
                        })
                        ->infoTip(__('Optional. When a quotation request arrives from the website, each address here gets an email with who asked and for what, and a link to the request. Separate addresses with a comma, up to :count. Leave it empty to send no email: CRM staff still get the notification in the bell. The email goes out through the email account set up in Integrations → Email Setup.', ['count' => StorefrontSetting::MAX_QUOTE_ALERT_EMAILS])),
                    TextInput::make('whatsapp_number')
                        ->tel()
                        ->maxLength(40)
                        ->infoTip(__('Optional. Used for quick customer contact buttons.')),
                    TextInput::make('phone_number')
                        ->label(__('Call support number'))
                        ->tel()
                        ->maxLength(40)
                        ->infoTip(__('Optional. Shows a "Call" button next to WhatsApp for customers who prefer to call.')),
                    TextInput::make('contact_email')
                        ->label(__('Support email'))
                        ->email()
                        ->maxLength(255)
                        ->infoTip(__('Shown on the Contact page. Leave blank to use the company\'s business email.')),
                    ...BanglaCompanion::pair(
                        TextInput::make('contact_hours')
                            ->label(__('Support hours'))
                            ->maxLength(120)
                            ->placeholder(__('Saturday-Friday, 10:00 AM to 10:00 PM'))
                            ->infoTip(__('Shown on the Contact page under the Call Us card.')),
                        'contact_hours',
                        fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS,
                    ),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Site Theme'))
                ->columnSpanFull()
                ->infoTip(__('Choose the storefront design and its homepage layout. Built-in preserves the current storefront, Marketplace Pro serves broad B2B commerce, and Noor Solar Energy adds a dedicated solar-sales experience.'))
                ->schema([
                    Select::make('storefront_theme')
                        ->label(__('Active theme'))
                        ->options(StorefrontThemeRegistry::themeOptions())
                        ->default(StorefrontThemeRegistry::BUILT_IN)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            $set('homepage_template', array_key_first(StorefrontThemeRegistry::templateOptions($state)));

                            if ($state === StorefrontThemeRegistry::MARKETPLACE_PRO) {
                                $set('theme_palette_preset', 'marketplace_pro');
                                foreach (StorefrontSetting::themePalettePresetFields('marketplace_pro') as $field => $color) {
                                    $set($field, $color);
                                }
                            }

                            if ($state === StorefrontThemeRegistry::NOOR_SOLAR) {
                                $set('theme_palette_preset', 'noor_solar');
                                foreach (StorefrontSetting::themePalettePresetFields('noor_solar') as $field => $color) {
                                    $set($field, $color);
                                }

                                $set('typography_preset', 'noor_solar');
                                foreach (StorefrontSetting::typographyPresetFields('noor_solar') as $field => $value) {
                                    $set($field, $value);
                                }
                            }
                        })
                        ->infoTip(fn (Get $get): string => __(StorefrontThemeRegistry::themeDescription($get('storefront_theme')))),
                    Select::make('homepage_template')
                        ->label(__('Homepage template'))
                        ->options(fn (Get $get): array => StorefrontThemeRegistry::templateOptions($get('storefront_theme')))
                        ->default(StorefrontThemeRegistry::BUILT_IN_DEFAULT)
                        ->required()
                        ->live()
                        ->infoTip(__('Templates change homepage composition while keeping catalog, product, cart, checkout, and account functionality intact.')),
                ])
                ->columns(2),

            Section::make(__('Marketplace Pro Features'))
                ->columnSpanFull()
                ->infoTip(__('Enable only the B2B features needed by this storefront. Template-specific controls appear automatically.'))
                ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO)
                ->schema([
                    Toggle::make('marketplace_quote_enabled')
                        ->label(__('Quote actions'))
                        ->default(true),
                    Toggle::make('marketplace_business_accounts_enabled')
                        ->label(__('Business account callouts'))
                        ->default(true),
                    Toggle::make('marketplace_business_strip_enabled')
                        ->label(__('Wholesale buyers banner'))
                        ->default(false)
                        ->infoTip(__('The business account banner (heading/text from Marketplace Pro Content) with the Open business account button, shown near the bottom of the hero homepage.'))
                        ->visible(fn (Get $get): bool => $get('homepage_template') === StorefrontThemeRegistry::MARKETPLACE_HERO),
                    Toggle::make('marketplace_trust_strip_enabled')
                        ->label(__('Trust and service strip'))
                        ->default(true),
                    Toggle::make('marketplace_deals_enabled')
                        ->label(__('Deals section'))
                        ->default(true),
                    Toggle::make('marketplace_categories_enabled')
                        ->label(__('Category section'))
                        ->default(true),
                    Toggle::make('marketplace_bulk_pricing_enabled')
                        ->label(__('Bulk pricing panel'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('homepage_template') === StorefrontThemeRegistry::MARKETPLACE_CAMPAIGN),
                    Toggle::make('marketplace_sidebar_enabled')
                        ->label(__('Category sidebar'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('homepage_template') === StorefrontThemeRegistry::MARKETPLACE_COMPACT),
                    Select::make('marketplace_product_limit')
                        ->label(__('Homepage product density'))
                        ->options([5 => '5 products', 8 => '8 products', 10 => '10 products', 12 => '12 products', 15 => '15 products', 20 => '20 products'])
                        ->default(10)
                        ->required(),
                ])
                ->columns(3)
                ->collapsible(),

            Section::make(fn (Get $get): string => $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB ? __('Market Hub header and footer') : __('Marketplace Pro Content'))
                ->columnSpanFull()
                ->infoTip(fn (Get $get): string => $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB
                    ? __('The announcement bar at the top, the hotline in the header, the subscribe band and the trust row at the bottom of every Market Hub page. Empty fields are hidden on the storefront — nothing is filled in automatically.')
                    : __('Theme-specific campaign copy. The hero shows your Hero Slides banner; the campaign text below is used only when no hero slide exists. Empty fields are hidden on the storefront — nothing is filled in automatically.'))
                ->visible(fn (Get $get): bool => in_array($get('storefront_theme'), [StorefrontThemeRegistry::MARKETPLACE_PRO, StorefrontThemeRegistry::MARKET_HUB], true))
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_campaign_badge')
                            ->label(__('Campaign badge'))
                            ->maxLength(60)
                            ->placeholder(__('WHOLESALE OFFERS'))
                            ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO),
                        'marketplace_campaign_badge',
                        fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO,
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_campaign_heading')
                            ->label(fn (Get $get): string => $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB ? __('Subscribe band heading') : __('Campaign heading'))
                            ->infoTip(fn (Get $get): ?string => $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB
                                ? __('Shown in the coloured band above the footer, next to the e-mail box. Put square brackets around words to colour them and asterisks to make them bold, for example: *Subscribe* & get [10% off] for your first order. Leave it empty to hide the band.')
                                : null)
                            ->maxLength(140)
                            ->placeholder(__('Up to 25% off on bulk orders'))
                            ->columnSpanFull(),
                        'marketplace_campaign_heading',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('marketplace_campaign_subheading')
                            ->label(__('Campaign description'))
                            ->rows(2)
                            ->maxLength(280)
                            ->placeholder(__('Factory-direct pricing and dependable nationwide support for every business order.'))
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO),
                        'marketplace_campaign_subheading',
                        fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO,
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_campaign_cta_label')
                            ->label(__('Campaign action label'))
                            ->maxLength(40)
                            ->placeholder(__('Shop wholesale'))
                            ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO),
                        'marketplace_campaign_cta_label',
                        fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO,
                    ),
                    Toggle::make('marketplace_utility_bar_enabled')
                        ->label(__('Show top utility bar message'))
                        ->default(false)
                        ->live(),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_utility_bar_text')
                            ->label(__('Utility bar message'))
                            ->maxLength(160)
                            ->visible(fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled'))
                            ->required(fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled')),
                        'marketplace_utility_bar_text',
                        fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled'),
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_utility_bar_label')
                            ->label(__('Utility bar label'))
                            ->infoTip(__('A short word in a white pill before the message, for example "Special". Optional.'))
                            ->maxLength(30)
                            ->visible(fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled') && $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB),
                        'marketplace_utility_bar_label',
                        fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled') && $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB,
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_utility_bar_link_label')
                            ->label(__('Utility bar link text'))
                            ->infoTip(__('An underlined link after the message, for example "Register now". Shown only with a link address.'))
                            ->maxLength(40)
                            ->visible(fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled') && $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB),
                        'marketplace_utility_bar_link_label',
                        fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled') && $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB,
                    ),
                    TextInput::make('marketplace_utility_bar_link_url')
                        ->label(__('Utility bar link address'))
                        ->url()
                        ->maxLength(255)
                        ->placeholder('https://')
                        ->visible(fn (Get $get): bool => (bool) $get('marketplace_utility_bar_enabled') && $get('storefront_theme') === StorefrontThemeRegistry::MARKET_HUB),
                    TextInput::make('marketplace_helpline')
                        ->label(__('Helpline number (header & checkout)'))
                        ->tel()
                        ->maxLength(40)
                        ->placeholder(__('01XXXXXXXXX')),
                    Repeater::make('marketplace_trust_items')
                        ->label(__('Trust strip items'))
                        ->infoTip(__('Up to 6 short reassurance items shown under the hero. Leave empty to reuse the Trust Strip messages.'))
                        ->schema([
                            Select::make('icon')
                                ->options(Lang::map(StorefrontSetting::MARKETPLACE_TRUST_ICONS))
                                ->default('shield')
                                ->required(),
                            TextInput::make('website_icon')
                                ->label(__('Website icon name'))
                                ->maxLength(60)
                                ->regex('/^sf-[a-z0-9][a-z0-9.-]{0,58}$/')
                                ->validationMessages(['regex' => __('A website icon name starts with sf- and uses lower-case English letters, numbers, dots and hyphens.')])
                                ->placeholder('sf-shippingbox')
                                ->infoTip(__('Optional. One of the Next.js website\'s own icons (sf-…); the website then draws it instead of the icon chosen on the left. The reseller (Blade) store keeps the icon on the left.')),
                            ...BanglaCompanion::pair(
                                TextInput::make('title')
                                    ->required()
                                    ->maxLength(60),
                                'title',
                            ),
                            ...BanglaCompanion::pair(
                                TextInput::make('subtitle')
                                    ->maxLength(80),
                                'subtitle',
                            ),
                        ])
                        ->columns(2)
                        ->maxItems(6)
                        ->reorderable()
                        ->defaultItems(0)
                        ->columnSpanFull(),
                    Repeater::make('marketplace_bulk_pricing_rows')
                        ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO)
                        ->label(__('Bulk pricing panel rows (Campaign-driven template)'))
                        ->infoTip(__('Each row is shown as label → value, e.g. your real volume pricing terms. The panel is hidden when empty.'))
                        ->schema([
                            TextInput::make('label')->required()->maxLength(60),
                            TextInput::make('value')->required()->maxLength(60),
                        ])
                        ->columns(2)
                        ->maxItems(8)
                        ->reorderable()
                        ->defaultItems(0)
                        ->columnSpanFull(),
                    ...BanglaCompanion::pair(
                        TextInput::make('marketplace_business_heading')
                            ->label(__('Business account callout heading'))
                            ->maxLength(140)
                            ->placeholder(__('Open a business account'))
                            ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO),
                        'marketplace_business_heading',
                        fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO,
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('marketplace_business_text')
                            ->label(__('Business account callout text'))
                            ->rows(2)
                            ->maxLength(280)
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO),
                        'marketplace_business_text',
                        fn (Get $get): bool => $get('storefront_theme') === StorefrontThemeRegistry::MARKETPLACE_PRO,
                    ),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Theme Color Palette'))
                ->columnSpanFull()
                ->infoTip(__('Configure shared brand colors first, then review the light and dark surfaces side by side. Each field maps to the same role across every storefront page.'))
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Section::make(__('Brand & Interaction Colors'))
                                ->key('brand_colours', isInheritable: false)
                                ->headerActions([LogoColoursAction::make()])
                                ->infoTip(__('Shared in both modes: actions, active navigation, focus, promotional highlights, and offer surfaces.'))
                                ->schema([
                                    Select::make('theme_palette_preset')
                                        ->label(__('Palette preset'))
                                        ->options(StorefrontSetting::themePalettePresetOptions())
                                        ->default('custom')
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                                            foreach (StorefrontSetting::themePalettePresetFields($state) as $field => $color) {
                                                $set($field, $color);
                                            }
                                        })
                                        ->infoTip(__('Start with an accessible professional palette, then fine-tune individual roles.')),
                                    Select::make('theme_mode')
                                        ->label(__('Default visitor mode'))
                                        ->options(Lang::map(StorefrontSetting::THEME_MODES))
                                        ->default('system')
                                        ->required()
                                        ->infoTip(__('Visitors can still switch mode; their choice is remembered.')),
                                    ColorPicker::make('theme_color')
                                        ->label(__('Primary — actions & active states'))
                                        ->default('#0F766E')
                                        ->live(onBlur: true)
                                        ->required(),
                                    Select::make('theme_foreground_mode')
                                        ->label(__('Text placed on primary'))
                                        ->options(Lang::map(StorefrontSetting::THEME_FOREGROUND_MODES))
                                        ->default('auto')
                                        ->required()
                                        ->infoTip(__('Auto calculates black or white for accessible contrast.')),
                                    ColorPicker::make('theme_secondary_color')
                                        ->label(__('Secondary — supporting surfaces'))
                                        ->default('#0F172A')
                                        ->live(onBlur: true)
                                        ->required(),
                                    ColorPicker::make('theme_accent_color')
                                        ->label(__('Accent — focus & promotion'))
                                        ->default('#F59E0B')
                                        ->live(onBlur: true)
                                        ->required(),
                                ])
                                ->columns(2)
                                ->columnSpanFull(),
                            Section::make(__('Light Mode'))
                                ->infoTip(__('Colors used when the storefront is in light mode. Keep primary text high contrast and muted text readable.'))
                                ->schema([
                                    ColorPicker::make('theme_background_color')
                                        ->label(__('Page canvas'))
                                        ->infoTip(__('Behind every section and card.'))
                                        ->default('#FFFFFF')
                                        ->live(onBlur: true)
                                        ->required(),
                                    ColorPicker::make('theme_surface_color')
                                        ->label(__('Cards & controls'))
                                        ->infoTip(__('Cards, dropdowns, headers, and form surfaces.'))
                                        ->default('#FFFFFF')
                                        ->live(onBlur: true)
                                        ->required(),
                                    ColorPicker::make('theme_text_color')
                                        ->label(__('Primary text'))
                                        ->infoTip(__('Headings, prices, labels, and important copy.'))
                                        ->default('#111827')
                                        ->live(onBlur: true)
                                        ->rule(fn (Get $get): Closure => self::contrastRule($get, 'theme_surface_color', 4.5, 'light cards and controls'))
                                        ->required(),
                                    ColorPicker::make('theme_muted_text_color')
                                        ->label(__('Secondary text'))
                                        ->infoTip(__('Descriptions, metadata, hints, and inactive navigation.'))
                                        ->default('#6B7280')
                                        ->live(onBlur: true)
                                        ->rule(fn (Get $get): Closure => self::contrastRule($get, 'theme_surface_color', 3, 'light cards and controls'))
                                        ->required(),
                                    ColorPicker::make('theme_border_color')
                                        ->label(__('Borders & dividers'))
                                        ->infoTip(__('Card outlines, fields, separators, and table rules.'))
                                        ->default('#E5E7EB')
                                        ->live(onBlur: true)
                                        ->required(),
                                ])
                                ->columns(2),
                            Section::make(__('Dark Mode'))
                                ->infoTip(__('Independent dark-mode surfaces. Avoid pure black cards so hierarchy and borders remain visible.'))
                                ->schema([
                                    ColorPicker::make('theme_dark_background_color')
                                        ->label(__('Page canvas'))
                                        ->infoTip(__('The darkest storefront background layer.'))
                                        ->default('#030712')
                                        ->live(onBlur: true)
                                        ->required(),
                                    ColorPicker::make('theme_dark_surface_color')
                                        ->label(__('Cards & controls'))
                                        ->infoTip(__('Raised cards, dropdowns, fields, and navigation surfaces.'))
                                        ->default('#111827')
                                        ->live(onBlur: true)
                                        ->required(),
                                    ColorPicker::make('theme_dark_text_color')
                                        ->label(__('Primary text'))
                                        ->infoTip(__('Headings, prices, labels, and important copy.'))
                                        ->default('#F3F4F6')
                                        ->live(onBlur: true)
                                        ->rule(fn (Get $get): Closure => self::contrastRule($get, 'theme_dark_surface_color', 4.5, 'dark cards and controls'))
                                        ->required(),
                                    ColorPicker::make('theme_dark_muted_text_color')
                                        ->label(__('Secondary text'))
                                        ->infoTip(__('Descriptions, metadata, hints, and inactive navigation.'))
                                        ->default('#9CA3AF')
                                        ->live(onBlur: true)
                                        ->rule(fn (Get $get): Closure => self::contrastRule($get, 'theme_dark_surface_color', 3, 'dark cards and controls'))
                                        ->required(),
                                    ColorPicker::make('theme_dark_border_color')
                                        ->label(__('Borders & dividers'))
                                        ->infoTip(__('Visible separation without high-contrast glare.'))
                                        ->default('#374151')
                                        ->live(onBlur: true)
                                        ->required(),
                                ])
                                ->columns(2),
                        ]),
                ])
                ->collapsible(),

            Section::make(__('Storefront Typography'))
                ->columnSpanFull()
                ->infoTip(__('Configure a readable type hierarchy. Presets use approved font stacks, 16px accessible defaults, balanced wrapping, and reliable fallbacks.'))
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Section::make(__('Font Pairing'))
                                ->infoTip(__('Choose a preset or pair heading and body fonts independently. Google Fonts load with display swap.'))
                                ->schema([
                                    Select::make('typography_preset')
                                        ->label(__('Typography preset'))
                                        ->options(StorefrontSetting::typographyPresetOptions())
                                        ->default('system')
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                                            foreach (StorefrontSetting::typographyPresetFields($state) as $field => $value) {
                                                $set($field, $value);
                                            }
                                        })
                                        ->infoTip(__('Includes system, modern, commerce, Bangla-optimized, and editorial pairings.')),
                                    Select::make('typography_heading_font')
                                        ->label(__('Heading font'))
                                        ->options(StorefrontSetting::fontOptions())
                                        ->default('system')
                                        ->required(),
                                    Select::make('typography_body_font')
                                        ->label(__('Body font'))
                                        ->options(StorefrontSetting::fontOptions())
                                        ->default('system')
                                        ->required(),
                                ])
                                ->columns(2),
                            Section::make(__('Reading & Hierarchy'))
                                ->infoTip(__('Controls readability, visual hierarchy, line length, and spacing without editing templates.'))
                                ->schema([
                                    Select::make('typography_base_size')
                                        ->label(__('Base font size'))
                                        ->options([
                                            14 => '14 px — compact',
                                            15 => '15 px — dense',
                                            16 => '16 px — recommended',
                                            17 => '17 px — large',
                                            18 => '18 px — extra large',
                                        ])
                                        ->default(16)
                                        ->required(),
                                    Select::make('typography_line_height')
                                        ->label(__('Reading line height'))
                                        ->options(Lang::map(StorefrontSetting::TYPOGRAPHY_LINE_HEIGHTS))
                                        ->default('normal')
                                        ->required(),
                                    Select::make('typography_content_width')
                                        ->label(__('Long-form line length'))
                                        ->options(Lang::map(StorefrontSetting::TYPOGRAPHY_CONTENT_WIDTHS))
                                        ->default('comfortable')
                                        ->required(),
                                    Select::make('typography_heading_weight')
                                        ->label(__('Heading weight'))
                                        ->options([500 => 'Medium 500', 600 => 'Semibold 600', 700 => 'Bold 700', 800 => 'Extra bold 800'])
                                        ->default(700)
                                        ->required(),
                                    Select::make('typography_heading_tracking')
                                        ->label(__('Heading letter spacing'))
                                        ->options(Lang::map(StorefrontSetting::TYPOGRAPHY_HEADING_TRACKING))
                                        ->default('tight')
                                        ->required(),
                                    Select::make('typography_scale')
                                        ->label(__('Heading scale'))
                                        ->options(Lang::map(StorefrontSetting::TYPOGRAPHY_SCALES))
                                        ->default('balanced')
                                        ->required(),
                                    Select::make('typography_body_weight')
                                        ->label(__('Body weight'))
                                        ->options([400 => 'Regular 400', 500 => 'Medium 500', 600 => 'Semibold 600'])
                                        ->default(400)
                                        ->required(),
                                    Select::make('typography_body_tracking')
                                        ->label(__('Body letter spacing'))
                                        ->options(Lang::map(StorefrontSetting::TYPOGRAPHY_BODY_TRACKING))
                                        ->default('normal')
                                        ->required(),
                                ])
                                ->columns(2),
                        ]),
                ])
                ->collapsible(),

            Section::make(__('Modern Appearance'))
                ->columnSpanFull()
                ->infoTip(__('Tune storefront width, responsive gutters, corner shape, card depth, and motion. Reduced-motion preferences always override animation settings.'))
                ->schema([
                    Select::make('appearance_preset')
                        ->label(__('Appearance preset'))
                        ->options(StorefrontSetting::appearancePresetOptions())
                        ->default('modern')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            foreach (StorefrontSetting::appearancePresetFields($state) as $field => $value) {
                                $set($field, $value);
                            }
                        })
                        ->infoTip(__('Apply a coherent modern, minimal, premium, or dense marketplace foundation.')),
                    Select::make('appearance_container_width')
                        ->label(__('Content width'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_CONTAINER_WIDTHS))
                        ->default('wide')
                        ->required(),
                    Select::make('appearance_page_gutter')
                        ->label(__('Responsive page gutter'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_PAGE_GUTTERS))
                        ->default('comfortable')
                        ->required(),
                    Select::make('appearance_corner_radius')
                        ->label(__('Corner style'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_CORNER_RADII))
                        ->default('soft')
                        ->required(),
                    Select::make('appearance_shadow')
                        ->label(__('Card depth'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_SHADOWS))
                        ->default('subtle')
                        ->required(),
                    Select::make('appearance_card_hover')
                        ->label(__('Card hover feedback'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_CARD_HOVERS))
                        ->default('subtle')
                        ->required(),
                    Select::make('appearance_motion')
                        ->label(__('Motion speed'))
                        ->options(Lang::map(StorefrontSetting::APPEARANCE_MOTION))
                        ->default('standard')
                        ->required(),
                ])
                ->columns(3)
                ->collapsible(),

            Section::make(__('Website text in Bangla'))
                ->columnSpanFull()
                ->infoTip(__('Choose the engine that writes the Bangla text: Google Cloud Translation, Microsoft Azure Translator, or an AI model. The AI model can be any OpenAI-compatible API (DeepSeek, OpenAI, OpenRouter and others) or Anthropic Claude. To switch the model, change its name below. Nothing is translated on its own: the AI icon inside a Bangla field, or the "Translate all to Bangla" button at the top of a page, does it, using the saved settings, so save first. "Test the engine" tries the settings typed here.'))
                ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS)
                ->schema([
                    Select::make('translation_engine')
                        ->label(__('Translation engine'))
                        ->options(TranslationEngine::options())
                        ->default(TranslationEngine::Google->value)
                        ->required()
                        ->native(false)
                        ->live()
                        ->infoTip(__('Which service writes the Bangla text. Google and Azure are translation services. The AI options use a language model, so another model can be used later by changing its name.')),
                    TextInput::make('translation_credentials.api_key')
                        ->label(__('Translation API key'))
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        ->hintAction(
                            Action::make('testTranslationEngine')
                                ->label(__('Test the engine'))
                                ->icon('heroicon-o-beaker')
                                ->color('gray')
                                ->action(function (Get $get): void {
                                    $settings = TranslationSettings::fromValues([
                                        'translation_engine' => $get('translation_engine'),
                                        'translation_model' => $get('translation_model'),
                                        'translation_base_url' => $get('translation_base_url'),
                                        'translation_credentials' => [
                                            'api_key' => $get('translation_credentials.api_key'),
                                            'region' => $get('translation_credentials.region'),
                                        ],
                                    ]);

                                    try {
                                        $answer = (new ContentTranslationService($settings))->testTranslation();
                                    } catch (Throwable $exception) {
                                        Notification::make()
                                            ->danger()
                                            ->title(__('The engine did not answer'))
                                            ->body(Str::limit($exception->getMessage(), 300))
                                            ->persistent()
                                            ->send();

                                        return;
                                    }

                                    Notification::make()
                                        ->success()
                                        ->title(__('The engine works. "Good morning" in Bangla: :answer', ['answer' => $answer]))
                                        ->send();
                                }),
                        )
                        ->infoTip(__('The key of the chosen engine: Google Cloud, Azure Translator or your AI provider. Stored encrypted. Used only when a translate button is clicked. Google needs the Cloud Translation API enabled.'))
                        ->columnSpanFull(),
                    TextInput::make('translation_credentials.region')
                        ->label(__('Azure region'))
                        ->maxLength(60)
                        ->visible(fn (Get $get): bool => $get('translation_engine') === TranslationEngine::Azure->value)
                        ->infoTip(__('Azure only, optional: the region of the Translator resource, for example eastus. Needed when the resource is regional.')),
                    TextInput::make('translation_base_url')
                        ->label(__('AI service address'))
                        ->url()
                        ->maxLength(255)
                        ->placeholder('https://api.deepseek.com')
                        ->visible(fn (Get $get): bool => $get('translation_engine') === TranslationEngine::OpenAi->value)
                        ->infoTip(__('The address of an OpenAI-compatible API, for example https://api.deepseek.com or https://api.openai.com/v1. It must start with https://.')),
                    TextInput::make('translation_model')
                        ->label(__('AI model name'))
                        ->maxLength(120)
                        ->placeholder(fn (Get $get): string => $get('translation_engine') === TranslationEngine::Anthropic->value ? 'claude-haiku-5-5' : 'deepseek-flash')
                        ->visible(fn (Get $get): bool => in_array($get('translation_engine'), [TranslationEngine::OpenAi->value, TranslationEngine::Anthropic->value], true))
                        ->infoTip(__('The exact model name the provider lists, for example deepseek-flash (DeepSeek) or claude-haiku-5-5 (Claude). Change it here to switch the model.')),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Homepage Content'))
                ->columnSpanFull()
                ->infoTip(__('Override the default homepage hero copy. Leave blank to use the automatic default.'))
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('hero_heading')
                            ->label(__('Hero heading'))
                            ->maxLength(120)
                            ->placeholder(__('Shop the latest from {company name}.'))
                            ->columnSpanFull(),
                        'hero_heading',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('hero_subheading')
                            ->label(__('Hero subheading'))
                            ->rows(2)
                            ->maxLength(240)
                            ->placeholder(__('Browse current products, order directly, and track purchases from one clean storefront.'))
                            ->columnSpanFull(),
                        'hero_subheading',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('hero_cta_label')
                            ->label(__('Hero call-to-action label'))
                            ->maxLength(40)
                            ->placeholder(__('Start shopping')),
                        'hero_cta_label',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('hero_secondary_cta_label')
                            ->label(__('Hero second button label'))
                            ->maxLength(60)
                            ->infoTip(__('A second, quieter button next to the main one. Used by websites whose hero has two buttons; leave empty when it has one.')),
                        'hero_secondary_cta_label',
                        fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS,
                    ),
                ])
                ->columns(2)
                ->visible(fn (Get $get): bool => in_array(
                    StorefrontThemeRegistry::normalizeTheme($get('storefront_theme')),
                    [StorefrontThemeRegistry::BUILT_IN, StorefrontThemeRegistry::NOOR_SOLAR],
                    true,
                ))
                ->collapsible(),

            Section::make(__('Trust Strip'))
                ->columnSpanFull()
                ->infoTip(__('Short reassurance lines shown as an icon row on the homepage. Leave a field blank to hide that item.'))
                ->schema([
                    TextInput::make('trust_strip_delivery')
                        ->label(__('Delivery message'))
                        ->maxLength(80)
                        ->placeholder(__('Fast delivery nationwide')),
                    TextInput::make('trust_strip_return')
                        ->label(__('Return/warranty message'))
                        ->maxLength(80)
                        ->placeholder(__('Easy returns within 7 days')),
                    TextInput::make('trust_strip_payment')
                        ->label(__('Payment message'))
                        ->maxLength(80)
                        ->placeholder(__('Cash on delivery available')),
                ])
                ->columns(3)
                ->visible(fn (Get $get): bool => ($get('storefront_theme') ?: StorefrontThemeRegistry::BUILT_IN) === StorefrontThemeRegistry::BUILT_IN)
                ->collapsible(),

            Section::make(__('Offer Countdown'))
                ->columnSpanFull()
                ->infoTip(__('An optional sitewide flash-sale banner with a countdown, shown on the homepage until it ends. Leave the title blank to hide it.'))
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('offer_title')
                            ->label(__('Offer title'))
                            ->maxLength(120)
                            ->placeholder(__('Flash Sale')),
                        'offer_title',
                    ),
                    TextInput::make('offer_discount_percent')
                        ->label(__('Discount %'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100),
                    DateTimePicker::make('offer_ends_at')
                        ->label(__('Ends at'))
                        ->infoTip(__('The banner disappears automatically once this time passes.')),
                ])
                ->columns(3)
                ->visible(fn (Get $get): bool => in_array($get('storefront_theme') ?: StorefrontThemeRegistry::BUILT_IN, [StorefrontThemeRegistry::BUILT_IN, StorefrontThemeRegistry::MARKET_HUB], true))
                ->collapsible(),

            Section::make(__('Domain and Launch Readiness'))
                ->columnSpanFull()
                ->infoTip(__('These fields power the Storefront Settings list readiness columns.'))
                ->schema([
                    TextInput::make('company_domain')
                        ->label(__('Storefront Domain'))
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) !== StorefrontSetting::SITE_NEXTJS)
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->dehydrateStateUsing(fn (?string $state): ?string => Company::normalizeDomain($state))
                        ->rule(function (Get $get, ?StorefrontSetting $record) {
                            $companyId = $get('company_id') ?: $record?->company_id;

                            return Rule::unique('companies', 'domain')
                                ->ignore($companyId)
                                ->whereNotNull('domain');
                        })
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (StorefrontSetting::nextjsDomainTaken((string) $value)) {
                                $fail(__('This domain is already used by a Next.js site.'));
                            }
                        })
                        ->infoTip(__('Example: zamzamgadgetbd.com. Do not include https:// or paths.'))
                        ->afterStateUpdated(fn (Set $set): mixed => $set('company_domain_verified', false))
                        ->afterStateHydrated(function (TextInput $component, ?StorefrontSetting $record): void {
                            $component->state($record?->company?->domain);
                        }),
                    Toggle::make('company_domain_verified')
                        ->label(__('Domain verified'))
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) !== StorefrontSetting::SITE_NEXTJS)
                        ->infoTip(__('Changing the domain resets this status. Save the new domain, verify DNS/server routing, then turn this on in a second save.'))
                        ->afterStateHydrated(function (Toggle $component, ?StorefrontSetting $record): void {
                            $component->state((bool) $record?->company?->domain_verified);
                        }),
                    TextInput::make('launch_readiness_display')
                        ->label(__('Launch Readiness'))
                        ->disabled()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (TextInput $component, ?StorefrontSetting $record): void {
                            $component->state($record ? self::readinessSummary($record) : 'Save first to calculate');
                        }),
                    Textarea::make('missing_setup_display')
                        ->label(__('Missing Setup'))
                        ->rows(3)
                        ->disabled()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (Textarea $component, ?StorefrontSetting $record): void {
                            $component->state($record ? self::missingSetup($record) : 'Save first to calculate');
                        }),
                    TextInput::make('visible_products_display')
                        ->label(__('Visible Products'))
                        ->disabled()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (TextInput $component, ?StorefrontSetting $record): void {
                            $component->state($record ? (string) self::productCount($record) : '0');
                        }),
                    TextInput::make('published_pages_display')
                        ->label(__('Published Pages'))
                        ->disabled()
                        ->dehydrated(false)
                        ->afterStateHydrated(function (TextInput $component, ?StorefrontSetting $record): void {
                            $component->state($record ? (string) self::pageCount($record) : '0');
                        }),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Branding'))
                ->columnSpanFull()
                ->schema([
                    FileUpload::make('logo')
                        ->label(__('Logo (light mode)'))
                        ->infoTip(__('Full horizontal logo with dark text, for a white or light header (the Next.js site sends it as logo_url). Put the white version in Logo (dark mode). Transparent PNG/SVG preferred. Recommended: 400x100px (4:1 ratio); shown at 40px height. When uploaded, it replaces the site name text in the storefront header. Raster images are automatically compressed to WebP; SVGs are kept as-is.'))
                        ->image()
                        ->maxSize(1024)
                        ->tap(static::browserCompactImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/logos', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (Get $get, ?StorefrontSetting $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
                        ->hintAction(static::selectFromMediaHubAction())
                        ->downloadable()
                        ->openable(),
                    FileUpload::make('logo_dark')
                        ->label(__('Logo (dark mode)'))
                        ->infoTip(__('Optional. White or light-colored logo for a dark header and dark mode visitors (the Next.js site sends it as logo_dark_url). Same recommended size: 400x100px. If empty, the light-mode logo is used in both modes. Raster images are automatically compressed to WebP; SVGs are kept as-is.'))
                        ->image()
                        ->maxSize(1024)
                        ->tap(static::browserCompactImagePrecompression())
                        ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/logos', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (Get $get, ?StorefrontSetting $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->hintAction(static::selectFromMediaHubAction())
                        ->downloadable()
                        ->openable(),
                    InfoTip::note(__('Homepage banners are managed in Storefront → Hero Slides (images, product links, scheduling, and mobile variants all live there).')),
                    FileUpload::make('favicon')
                        ->label(__('Favicon'))
                        ->infoTip(__('Small square icon shown in the browser tab. Recommended: 64x64px or larger square PNG/ICO/SVG. If empty, the browser default is used.'))
                        ->image()
                        ->maxSize(512)
                        ->acceptedFileTypes(['image/png', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/svg+xml', 'image/webp'])
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/logos', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (Get $get, ?StorefrontSetting $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->hintAction(static::selectFromMediaHubAction())
                        ->downloadable()
                        ->openable(),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Checkout & Delivery'))
                ->columnSpanFull()
                ->infoTip(__('Controls shown on the one-page storefront checkout.'))
                ->schema([
                    InfoTip::note(__('The main checkout page\'s payment methods (Cash on Delivery, bKash, Nagad, and any other manual or online channel) are managed in Storefront → Payment Methods — add, reorder, enable/disable, or edit instructions for each one there. The fields below are still used only by the single-product Offer checkout pages.')),
                    Toggle::make('cod_enabled')
                        ->label(__('Offer pages: enable Cash on Delivery'))
                        ->default(true),
                    TextInput::make('delivery_first_kg_inside')
                        ->label(__('First 1 kg — inside Dhaka'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(70)
                        ->minValue(0)
                        ->required(),
                    TextInput::make('delivery_first_kg_outside')
                        ->label(__('First 1 kg — outside Dhaka'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(110)
                        ->minValue(0)
                        ->required(),
                    TextInput::make('delivery_additional_per_kg')
                        ->label(__('Each additional started kg'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(20)
                        ->minValue(0)
                        ->required()
                        ->infoTip(__('The total product weight is rounded up to the next whole kilogram.')),
                    TextInput::make('delivery_time_inside')
                        ->label(__('Delivery time — inside Dhaka'))
                        ->maxLength(120)
                        ->placeholder(__('e.g. 1–2 days'))
                        ->infoTip(__('Shown at checkout and on product pages. Leave empty to show no delivery time.')),
                    TextInput::make('delivery_time_outside')
                        ->label(__('Delivery time — outside Dhaka'))
                        ->maxLength(120)
                        ->placeholder(__('e.g. 3–5 days'))
                        ->infoTip(__('Shown at checkout and on product pages. Leave empty to show no delivery time.')),
                    Toggle::make('vat_enabled')
                        ->label(__('Charge VAT on storefront orders'))
                        ->default(false)
                        ->live()
                        ->infoTip(__('Off by default. VAT is calculated on the product subtotal only (delivery is not taxed).'))
                        ->columnSpanFull(),
                    TextInput::make('vat_rate')
                        ->label(__('VAT rate'))
                        ->numeric()
                        ->suffix('%')
                        ->minValue(0)
                        ->maxValue(100)
                        ->default(0)
                        ->required(fn (Get $get): bool => (bool) $get('vat_enabled'))
                        ->visible(fn (Get $get): bool => (bool) $get('vat_enabled')),
                    Select::make('vat_mode')
                        ->label(__('Product prices are'))
                        ->options([
                            StorefrontSetting::VAT_MODE_EXCLUSIVE => 'Excluding VAT — add VAT on top at checkout',
                            StorefrontSetting::VAT_MODE_INCLUSIVE => 'Including VAT — show the VAT share only',
                        ])
                        ->default(StorefrontSetting::VAT_MODE_EXCLUSIVE)
                        ->required(fn (Get $get): bool => (bool) $get('vat_enabled'))
                        ->visible(fn (Get $get): bool => (bool) $get('vat_enabled')),
                    Toggle::make('vat_use_product_rate')
                        ->label(__('Use each product\'s own VAT rate'))
                        ->infoTip(__('When on, a product\'s VAT rate from Products → VAT rate is used for that item; products without one use the store rate above.'))
                        ->visible(fn (Get $get): bool => (bool) $get('vat_enabled')),
                    TextInput::make('vat_label')
                        ->label(__('VAT label'))
                        ->maxLength(40)
                        ->placeholder(__('VAT'))
                        ->visible(fn (Get $get): bool => (bool) $get('vat_enabled')),
                    Textarea::make('inside_dhaka_keywords')
                        ->label(__('Inside-Dhaka address keywords'))
                        ->rows(4)
                        ->infoTip(__('One keyword per line or comma-separated. Checkout detects the area from the delivery address. Leave empty to use the built-in Dhaka locality list.'))
                        ->columnSpanFull(),
                    Toggle::make('new_customer_delivery_advance_enabled')
                        ->label(__('Require new-customer delivery advance'))
                        ->default(true)
                        ->infoTip(__('A new customer/order is created only after the online gateway verifies this payment.')),
                    Textarea::make('new_customer_advance_message')
                        ->label(__('New-customer payment message'))
                        ->rows(5)
                        ->maxLength(2000)
                        ->placeholder(StorefrontSetting::DEFAULT_NEW_CUSTOMER_ADVANCE_MESSAGE)
                        ->columnSpanFull(),
                    TextInput::make('manual_bkash_number')
                        ->label(__('Offer pages: bKash Send Money number'))
                        ->maxLength(20)
                        ->placeholder(__('01XXXXXXXXX')),
                    Textarea::make('manual_bkash_instructions')
                        ->label(__('Offer pages: bKash instructions'))
                        ->rows(2)
                        ->maxLength(500)
                        ->placeholder(__('Send Money to this number, then enter the Transaction ID below.'))
                        ->columnSpanFull(),
                    TextInput::make('manual_nagad_number')
                        ->label(__('Offer pages: Nagad Send Money number'))
                        ->maxLength(20)
                        ->placeholder(__('01XXXXXXXXX')),
                    Textarea::make('manual_nagad_instructions')
                        ->label(__('Offer pages: Nagad instructions'))
                        ->rows(2)
                        ->maxLength(500)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Checkout Protection'))
                ->columnSpanFull()
                ->infoTip(__('Validate Bangladesh phone numbers, enforce customer blacklists, and limit repeated storefront orders. Start with Observe only to review violations without blocking customers.'))
                ->schema([
                    Select::make('checkout_policy_mode')
                        ->label(__('Policy mode'))
                        ->options(Lang::map(StorefrontSetting::CHECKOUT_POLICY_MODES))
                        ->default(StorefrontSetting::CHECKOUT_POLICY_OFF)
                        ->required()
                        ->live(),
                    Toggle::make('checkout_validate_bd_phone')
                        ->label(__('Require a valid Bangladesh mobile number'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    Toggle::make('checkout_block_phone')
                        ->label(__('Enforce phone blacklist'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    Toggle::make('checkout_block_email')
                        ->label(__('Enforce email blacklist'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    Toggle::make('checkout_block_ip')
                        ->label(__('Enforce IP blacklist'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    Toggle::make('checkout_order_limit_enabled')
                        ->label(__('Limit repeated orders'))
                        ->default(false)
                        ->live()
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    TextInput::make('checkout_order_limit_count')
                        ->label(__('Maximum recent orders'))
                        ->integer()
                        ->default(1)
                        ->minValue(1)
                        ->maxValue(100)
                        ->required()
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF && (bool) $get('checkout_order_limit_enabled')),
                    TextInput::make('checkout_order_limit_hours')
                        ->label(__('Order-limit window (hours)'))
                        ->integer()
                        ->default(24)
                        ->minValue(1)
                        ->maxValue(168)
                        ->required()
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF && (bool) $get('checkout_order_limit_enabled')),
                    TextInput::make('checkout_policy_contact_phone')
                        ->label(__('Checkout support phone'))
                        ->tel()
                        ->maxLength(40)
                        ->infoTip(__('Shown in the generic blocked-checkout message; the exact policy violation remains private.'))
                        ->visible(fn (Get $get): bool => $get('checkout_policy_mode') !== StorefrontSetting::CHECKOUT_POLICY_OFF),
                    Toggle::make('risk_payment_enabled')
                        ->label(__('Use courier history for advance eligibility'))
                        ->default(false)
                        ->live()
                        ->infoTip(__('Checks configured Pathao, Steadfast, and RedX accounts at submit time. If every provider is unavailable, checkout continues without a risk advance.')),
                    TextInput::make('risk_payment_success_ratio_threshold')
                        ->label(__('Minimum successful-delivery ratio'))
                        ->integer()
                        ->suffix('%')
                        ->default(70)
                        ->minValue(0)
                        ->maxValue(100)
                        ->required()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled')),
                    Select::make('risk_payment_advance_type')
                        ->label(__('Risk advance calculation'))
                        ->options(Lang::map(StorefrontSetting::RISK_ADVANCE_TYPES))
                        ->default(StorefrontSetting::RISK_ADVANCE_FIXED)
                        ->required()
                        ->live()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled')),
                    TextInput::make('risk_payment_advance_amount')
                        ->label(__('Fixed risk advance'))
                        ->numeric()
                        ->prefix('৳')
                        ->default(100)
                        ->minValue(0)
                        ->required()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled') && $get('risk_payment_advance_type') === StorefrontSetting::RISK_ADVANCE_FIXED),
                    TextInput::make('risk_payment_advance_percent')
                        ->label(__('Risk advance percentage'))
                        ->integer()
                        ->suffix('%')
                        ->default(20)
                        ->minValue(0)
                        ->maxValue(100)
                        ->required()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled') && $get('risk_payment_advance_type') === StorefrontSetting::RISK_ADVANCE_PERCENT),
                    Select::make('risk_payment_zero_history_action')
                        ->label(__('When couriers report no history'))
                        ->options(Lang::map(StorefrontSetting::RISK_ZERO_HISTORY_ACTIONS))
                        ->default(StorefrontSetting::RISK_ZERO_HISTORY_ALLOW_COD)
                        ->required()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled')),
                    Textarea::make('risk_payment_customer_message')
                        ->label(__('Customer-facing advance notice'))
                        ->rows(3)
                        ->maxLength(1000)
                        ->placeholder(StorefrontSetting::DEFAULT_RISK_PAYMENT_CUSTOMER_MESSAGE)
                        ->infoTip(__('Keep this generic; courier scores and internal thresholds are never shown to customers.'))
                        ->columnSpanFull()
                        ->visible(fn (Get $get): bool => (bool) $get('risk_payment_enabled')),
                ])
                ->columns(2)
                ->collapsible()
                ->collapsed(),

            Section::make(__('Thank-you & Complaint Integration'))
                ->columnSpanFull()
                ->infoTip(__('Company-specific WhatsApp CTA and Telegram destination for customer complaints.'))
                ->schema([
                    TextInput::make('whatsapp_group_url')
                        ->label(__('WhatsApp group invite URL'))
                        ->url()
                        ->maxLength(500)
                        ->placeholder(StorefrontSetting::DEFAULT_WHATSAPP_GROUP_URL),
                    Textarea::make('whatsapp_group_message')
                        ->label(__('WhatsApp group CTA message'))
                        ->rows(3)
                        ->maxLength(1000)
                        ->placeholder(StorefrontSetting::DEFAULT_WHATSAPP_GROUP_MESSAGE)
                        ->columnSpanFull(),
                    Toggle::make('complaint_telegram_enabled')
                        ->label(__('Send complaints to Telegram'))
                        ->default(false),
                    TextInput::make('telegram_credentials.chat_id')
                        ->label(__('Telegram chat ID'))
                        ->maxLength(100)
                        ->infoTip(__('Use the company-specific group, channel, or account chat ID.')),
                    TextInput::make('telegram_credentials.bot_token')
                        ->label(__('Telegram bot token'))
                        ->password()
                        ->revealable()
                        ->maxLength(255)
                        ->infoTip(__('Stored encrypted. Add the bot to the selected company chat.')),
                ])
                ->columns(2)
                ->collapsible()
                ->collapsed(),

            Section::make(__('Customer Notifications & Reminders'))
                ->columnSpanFull()
                ->infoTip(__('The SMS gateway (login OTP, password recovery, abandoned-cart reminders) and the SMTP email are set up in Settings → Integrations → SMS Gateway and Email Setup. WhatsApp reminders run hourly via the scheduler.'))
                ->schema([
                    Toggle::make('abandoned_cart_reminders_enabled')
                        ->label(__('Enable reminders'))
                        ->default(false),
                    Toggle::make('checkout_autosave_enabled')
                        ->label(__('Capture incomplete checkout details'))
                        ->default(false)
                        ->infoTip(__('Securely saves valid name, phone, email, and address fields while the customer types. Email and address are encrypted at rest.')),
                    TextInput::make('abandoned_cart_delay_hours')
                        ->label(__('Remind after (hours)'))
                        ->integer()
                        ->default(6)
                        ->minValue(1)
                        ->maxValue(168),
                    Select::make('notification_credentials.whatsapp_channel_id')
                        ->label(__('WhatsApp Chat Channel'))
                        ->options(function (Get $get, ?StorefrontSetting $record): array {
                            $companyId = $get('company_id') ?: $record?->company_id ?: app(CompanyContext::class)->company()?->getKey();

                            return $companyId ? ConversationChannel::withoutGlobalScopes()->withoutTrashed()
                                ->where('company_id', $companyId)
                                ->where('provider', 'whatsapp')
                                ->where('is_active', true)
                                ->orderBy('display_name')
                                ->get()
                                ->mapWithKeys(fn (ConversationChannel $channel): array => [
                                    $channel->getKey() => "{$channel->display_name} ({$channel->external_id})",
                                ])
                                ->all() : [];
                        })
                        ->searchable()
                        ->preload()
                        ->infoTip(__('Recommended: use the company’s tested Chat Channel so the Inbox and reminders share one encrypted token and Phone Number ID.')),
                    TextInput::make('notification_credentials.whatsapp_token')
                        ->label(__('Legacy WhatsApp token'))
                        ->password()
                        ->revealable()
                        ->maxLength(500)
                        ->infoTip(__('Backward-compatible fallback only. Clear after selecting and verifying a Chat Channel.')),
                    TextInput::make('notification_credentials.whatsapp_phone_number_id')
                        ->label(__('Legacy WhatsApp Phone Number ID'))
                        ->maxLength(100)
                        ->infoTip(__('Backward-compatible fallback only when no active Chat Channel is available.')),
                    TextInput::make('notification_credentials.whatsapp_template_name')
                        ->label(__('WhatsApp template name'))
                        ->maxLength(100)
                        ->infoTip(__('Meta-approved template with two body variables: customer name and store name.')),
                    TextInput::make('notification_credentials.whatsapp_template_language')
                        ->label(__('WhatsApp template language'))
                        ->maxLength(10)
                        ->placeholder(__('bn')),
                    TextInput::make('notification_credentials.whatsapp_recovery_template_name')
                        ->label(__('WhatsApp recovery-link template'))
                        ->maxLength(100)
                        ->infoTip(__('Optional Meta-approved template with three body variables: customer name, store name, and recovery URL. When empty, the existing two-variable reminder template remains unchanged.')),
                ])
                ->columns(2)
                ->collapsible()
                ->collapsed(),

            Section::make(__('Lead Follow-up Reminders'))
                ->columnSpanFull()
                // Read from the company's primary row (the Next.js site once it has one), so it is not offered on the other.
                ->visible(fn (?StorefrontSetting $record): bool => ! $record || $record->isPrimary())
                ->infoTip(__('When a lead\'s next follow-up date arrives, the assigned staff member is notified in-app, and (when enabled here) the lead is messaged over WhatsApp with an SMS fallback. Runs every 15 minutes via the scheduler. Uses the SMS gateway from Settings → Integrations and the WhatsApp Chat Channel configured above.'))
                ->schema([
                    Toggle::make('lead_follow_up_reminders_enabled')
                        ->label(__('Message the lead automatically'))
                        ->default(false)
                        ->infoTip(__('Staff are always notified in-app when a follow-up is due, regardless of this toggle.'))
                        ->columnSpanFull(),
                    TextInput::make('notification_credentials.lead_follow_up_whatsapp_template_name')
                        ->label(__('WhatsApp template name'))
                        ->maxLength(100)
                        ->infoTip(__('Meta-approved template with one body variable: the lead\'s name.')),
                    Textarea::make('notification_credentials.lead_follow_up_sms_body')
                        ->label(__('SMS fallback message'))
                        ->rows(3)
                        ->maxLength(500)
                        ->placeholder(__('Hi {{name}}, following up on your interest — reply to this SMS or call us any time.'))
                        ->infoTip(__('Sent when the WhatsApp template is empty, unset, or fails to deliver. Use {{name}} as a placeholder.')),
                ])
                ->columns(2)
                ->collapsible()
                ->collapsed(),

            Section::make(__('Navigation Menus'))
                ->columnSpanFull()
                ->infoTip(__('Links shown in the storefront header navigation and the footer "Quick links" column. Leave empty to use the automatic defaults (Shop all, Track order, Account / published pages).'))
                ->schema([
                    self::menuRepeater('header_menu', 'Header menu'),
                    self::menuRepeater('footer_menu', 'Footer menu'),
                ])
                ->collapsible()
                ->collapsed(),

            Section::make(__('Footer Builder'))
                ->key('footer_builder')
                ->columnSpanFull()
                ->headerActions([NextjsDesignSections::loadStarterFooterAction()])
                ->infoTip(__('Add, remove, and reorder the sections shown in the public footer. Leave empty to use the automatic default footer (brand, quick links, contact, bottom bar). Use "Custom links column", "Custom text", "Payment badges" and "Image / badge" to build any extra column you need.'))
                ->schema([
                    Repeater::make('social_links')
                        ->label(__('Social links'))
                        ->columnSpanFull()
                        ->reorderable()
                        ->defaultItems(0)
                        ->itemLabel(fn (array $state): ?string => Lang::map(StorefrontSetting::SOCIAL_PLATFORMS)[$state['platform'] ?? ''] ?? null)
                        ->addActionLabel(__('Add social link'))
                        ->schema([
                            Select::make('platform')
                                ->options(Lang::map(StorefrontSetting::SOCIAL_PLATFORMS))
                                ->required(),
                            TextInput::make('url')
                                ->label(__('Profile URL'))
                                ->url()
                                ->required()
                                ->maxLength(500),
                        ])
                        ->columns(2),

                    ColorPicker::make('site_design.footer.background_light')
                        ->label(__('Footer background colour (light mode)'))
                        ->default(StorefrontSiteDesign::DEFAULT_FOOTER_BACKGROUND_LIGHT)
                        ->infoTip(__('Used by the Next.js site when the visitor is in light mode, with the light-mode logo. The text colour adjusts to stay readable.'))
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS),

                    ColorPicker::make('site_design.footer.background')
                        ->label(__('Footer background colour (dark mode)'))
                        ->default(StorefrontSiteDesign::DEFAULT_FOOTER_BACKGROUND)
                        ->infoTip(__('Used by the Next.js site when the visitor is in dark mode, with the dark-mode logo. The text colour adjusts to stay readable.'))
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS),

                    Repeater::make('footer_blocks')
                        ->label(__('Footer sections'))
                        ->columnSpanFull()
                        ->reorderable()
                        ->collapsible()
                        ->defaultItems(0)
                        ->default(StorefrontSetting::DEFAULT_FOOTER_BLOCKS)
                        ->itemLabel(fn (array $state): ?string => isset(Lang::map(StorefrontSetting::FOOTER_BLOCK_TYPES)[$state['type'] ?? '']) ? __(Lang::map(StorefrontSetting::FOOTER_BLOCK_TYPES)[$state['type']]) : null)
                        ->addActionLabel(__('Add footer section'))
                        ->schema([
                            Select::make('type')
                                ->options(fn (): array => array_map(fn (string $label): string => __($label), StorefrontSetting::FOOTER_BLOCK_TYPES))
                                ->live()
                                ->required(),

                            ...BanglaCompanion::nested(TextInput::make('data.heading')
                                ->label(__('Heading'))
                                ->maxLength(100)
                                ->visible(fn (Get $get): bool => in_array($get('type'), ['quick_links', 'contact_info', 'social_links', 'custom_links', 'custom_text', 'payment_methods', 'image'], true)), fn (Get $get): bool => in_array($get('type'), ['quick_links', 'contact_info', 'social_links', 'custom_links', 'custom_text', 'payment_methods', 'image'], true)),

                            Toggle::make('data.own_column')
                                ->label(__('Show as its own column'))
                                ->infoTip(__('Off: on the Next.js site this block sits under the column before it.'))
                                ->visible(fn (Get $get): bool => in_array($get('type'), ['social_links', 'custom_text', 'payment_methods', 'image'], true)),

                            Toggle::make('data.show_logo')
                                ->label(__('Show logo instead of company name'))
                                ->visible(fn (Get $get): bool => $get('type') === 'brand_about'),
                            ...BanglaCompanion::nested(Textarea::make('data.text')
                                ->label(fn (Get $get): string => $get('type') === 'brand_about' ? 'About text' : __('Text'))
                                ->rows(3)
                                ->maxLength(1000)
                                ->placeholder(fn (Get $get): ?string => $get('type') === 'brand_about' ? 'Browse curated products, place direct orders, and track storefront purchases from {company name}.' : null)
                                ->visible(fn (Get $get): bool => in_array($get('type'), ['brand_about', 'custom_text'], true)), fn (Get $get): bool => in_array($get('type'), ['brand_about', 'custom_text'], true)),
                            ...BanglaCompanion::nested(TextInput::make('data.tagline')
                                ->label(__('Tagline'))
                                ->maxLength(80)
                                ->infoTip(__('Shown under the site name on the Next.js site. Leave blank to use the header tagline.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'brand_about'), fn (Get $get): bool => $get('type') === 'brand_about'),

                            ...BanglaCompanion::nested(Textarea::make('data.address')
                                ->label(__('Address'))
                                ->rows(2)
                                ->maxLength(300)
                                ->infoTip(__('Leave blank to use the company address.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'contact_info'), fn (Get $get): bool => $get('type') === 'contact_info'),
                            TextInput::make('data.email')
                                ->label(__('Email'))
                                ->email()
                                ->maxLength(120)
                                ->infoTip(__('Leave blank to use the support email.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'contact_info'),
                            Textarea::make('data.phones')
                                ->label(__('Phone numbers'))
                                ->rows(2)
                                ->infoTip(__('One per line, up to 4. Leave blank to use the support number and helpline.'))
                                ->formatStateUsing(fn ($state): ?string => is_array($state) ? implode("\n", $state) : $state)
                                ->visible(fn (Get $get): bool => $get('type') === 'contact_info'),
                            ...BanglaCompanion::nested(TextInput::make('data.trade_license')
                                ->label(__('Trade licence line'))
                                ->maxLength(120)
                                ->placeholder(__('Trade License: ...'))
                                ->visible(fn (Get $get): bool => $get('type') === 'contact_info'), fn (Get $get): bool => $get('type') === 'contact_info'),
                            Toggle::make('data.show_hours')
                                ->label(__('Show the support hours'))
                                ->visible(fn (Get $get): bool => $get('type') === 'contact_info'),

                            NextjsDesignSections::linkRepeater('data.links', __('Links'), 12)
                                ->visible(fn (Get $get): bool => $get('type') === 'custom_links'),

                            ...BanglaCompanion::nested(TextInput::make('data.button_label')
                                ->label(__('Button label'))
                                ->maxLength(40)
                                ->visible(fn (Get $get): bool => $get('type') === 'custom_text'), fn (Get $get): bool => $get('type') === 'custom_text'),
                            TextInput::make('data.button_url')
                                ->label(__('Button link'))
                                ->maxLength(500)
                                ->visible(fn (Get $get): bool => $get('type') === 'custom_text'),

                            Repeater::make('data.items')
                                ->label(__('Badges'))
                                ->columnSpanFull()
                                ->reorderable()
                                ->defaultItems(0)
                                ->maxItems(8)
                                ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                                ->addActionLabel(__('Add badge'))
                                ->schema([
                                    ...BanglaCompanion::nested(TextInput::make('label')->label(__('Label'))->required()->maxLength(24)),
                                    Select::make('tone')
                                        ->label(__('Colour'))
                                        ->options(fn (): array => array_map(fn (string $label): string => __($label), StorefrontSiteDesign::PAYMENT_TONES))
                                        ->default('neutral')
                                        ->native(false),
                                ])
                                ->columns(2)
                                ->visible(fn (Get $get): bool => $get('type') === 'payment_methods'),

                            static::designImageUpload('data.image', __('Image'))
                                ->visible(fn (Get $get): bool => $get('type') === 'image'),
                            ...BanglaCompanion::nested(TextInput::make('data.alt')
                                ->label(__('Description of the image'))
                                ->maxLength(120)
                                ->visible(fn (Get $get): bool => $get('type') === 'image'), fn (Get $get): bool => $get('type') === 'image'),
                            TextInput::make('data.url')
                                ->label(__('Link'))
                                ->maxLength(500)
                                ->visible(fn (Get $get): bool => $get('type') === 'image'),

                            ...BanglaCompanion::nested(TextInput::make('data.copyright_text')
                                ->label(__('Copyright text'))
                                ->maxLength(255)
                                ->placeholder(__('© {year} {company_name}. All rights reserved.'))
                                ->infoTip(__('Supports {year} and {company_name} tokens.'))
                                ->columnSpanFull()
                                ->visible(fn (Get $get): bool => $get('type') === 'bottom_bar'), fn (Get $get): bool => $get('type') === 'bottom_bar'),
                            ...BanglaCompanion::nested(TextInput::make('data.center_text')
                                ->label(__('Middle text'))
                                ->maxLength(160)
                                ->placeholder(__('Developed by ...'))
                                ->infoTip(__('Shown in the middle of the bottom bar on the Next.js site.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'bottom_bar'), fn (Get $get): bool => $get('type') === 'bottom_bar'),
                            TextInput::make('data.center_url')
                                ->label(__('Middle text link'))
                                ->maxLength(500)
                                ->placeholder(__('https://example.com'))
                                ->infoTip(__('Optional. Makes the middle text a link.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'bottom_bar'),
                            ...BanglaCompanion::nested(TextInput::make('data.right_text')
                                ->label(__('Right-hand text'))
                                ->maxLength(160)
                                ->placeholder(__('Developed with {heart} for Bangladesh'))
                                ->infoTip(__('Use {heart} for a red heart.'))
                                ->visible(fn (Get $get): bool => $get('type') === 'bottom_bar'), fn (Get $get): bool => $get('type') === 'bottom_bar'),
                            Repeater::make('data.legal_links')
                                ->label(__('Legal links'))
                                ->schema([
                                    ...BanglaCompanion::nested(TextInput::make('label')->required()->maxLength(60)),
                                    Select::make('page_id')
                                        ->label(__('Page'))
                                        ->options(function (?StorefrontSetting $record): array {
                                            $companyId = $record?->company_id ?: app(CompanyContext::class)->company()?->getKey();

                                            return $companyId ? StorefrontPage::withoutGlobalScopes()->withoutTrashed()
                                                ->where('company_id', $companyId)
                                                ->when($record, fn ($query) => $query->forSite($record))
                                                ->where('is_published', true)
                                                ->orderBy('title')
                                                ->pluck('title', 'id')
                                                ->all() : [];
                                        })
                                        ->required(),
                                ])
                                ->columns(2)
                                ->defaultItems(0)
                                ->addActionLabel(__('Add legal link'))
                                ->visible(fn (Get $get): bool => $get('type') === 'bottom_bar'),
                        ])
                        ->columns(1),
                ])
                ->collapsible()
                ->collapsed(),

            Section::make(__('SEO'))
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('meta_title')
                            ->maxLength(70),
                        'meta_title',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('meta_description')
                            ->rows(3)
                            ->maxLength(160)
                            ->columnSpanFull(),
                        'meta_description',
                    ),
                    FileUpload::make('og_image')
                        ->label(__('Share picture'))
                        ->infoTip(__('The picture Facebook and WhatsApp show when someone shares the home page or a category page of the website. Recommended: 1200x630px (1.91:1). Raster images are automatically compressed to WebP.'))
                        ->image()
                        ->tap(static::browserImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/share', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (Get $get, ?StorefrontSetting $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->saveUploadedFileUsing(static::optimizeImageUpload())
                        ->hintAction(static::selectFromMediaHubAction())
                        ->visible(fn (Get $get): bool => ($get('site_type') ?: StorefrontSetting::SITE_BLADE) === StorefrontSetting::SITE_NEXTJS)
                        ->downloadable()
                        ->openable()
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Next.js Site'))
                ->columnSpanFull()
                ->infoTip(__('This is the headless Next.js site. It reads this row — and only this row — through the ERP API, so everything on these pages customises the main storefront without touching the Blade (reseller) storefront.'))
                ->schema([
                    Toggle::make('nextjs_site_enabled')
                        ->label(__('Enable Next.js site API'))
                        ->default(false)
                        ->infoTip(__('When off, the Next.js site receives a 403 from /api/v1/storefront/*.')),
                    TextInput::make('nextjs_site_domain')
                        ->label(__('Next.js site domain'))
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->dehydrateStateUsing(fn (?string $state): ?string => Company::normalizeDomain($state))
                        ->rule(fn (Get $get, ?StorefrontSetting $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            $conflict = StorefrontSetting::nextjsDomainConflict(
                                (string) $value,
                                $get('company_id') ?: $record?->company_id,
                            );

                            if ($conflict) {
                                $fail($conflict);
                            }
                        })
                        ->infoTip(__('Example: zamzamint.com. Do not include https:// or paths.'))
                        ->afterStateUpdated(fn (Set $set): mixed => $set('nextjs_site_domain_verified', false)),
                    Toggle::make('nextjs_site_domain_verified')
                        ->label(__('Domain verified'))
                        ->infoTip(__('Changing the domain resets this status. Save the new domain, point DNS to the Coolify app, then turn this on in a second save.')),
                    InfoTip::note(__('Create the API key and the cache-refresh webhook under Settings → Integrations → Website API. Keep the key in the Next.js server environment only, never in browser code.')),
                ])
                ->columns(2)
                ->collapsible(),

            ...NextjsDesignSections::sections(),

            ...NextjsContentSections::sections(),
        ];

        $sectionKeys = [
            'publishing',
            'theme',
            'theme',
            'homepage',
            'design',
            'design',
            'design',
            'nextjs_site',
            'homepage',
            'homepage',
            'homepage',
            'launch_branding',
            'launch_branding',
            'checkout',
            'checkout',
            'integrations',
            'notifications',
            'notifications',
            'navigation_seo',
            'navigation_seo',
            'navigation_seo',
            'nextjs_site',
            'nextjs_design',
            'nextjs_design',
            'nextjs_design',
            'nextjs_design',
            'nextjs_design',
            // NextjsContentSections::sections(): company, company profile, process, closing CTA, about, photos, google,
            // warranty, guest-post portal, brands. One key per section: a section without its key falls back to "publishing"
            // and is hidden on the Website Content tab.
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
            'nextjs_content',
        ];

        foreach ($components as $index => $component) {
            $section = $sectionKeys[$index] ?? 'publishing';

            $component
                ->hidden(fn ($livewire, Get $get): bool => (method_exists($livewire, 'isStorefrontSectionActive')
                    && ! $livewire->isStorefrontSectionActive($section))
                    || ! self::sectionAppliesToSite($section, (string) ($get('site_type') ?: StorefrontSetting::SITE_BLADE)))
                ->dehydratedWhenHidden()
                ->extraAttributes(['class' => 'zz-storefront-settings-anchor']);
        }

        return $schema->columns(1)->components($components);
    }

    /**
     * An image field for the Home Page Builder and the Footer Builder: stored
     * under the company's own public folder, so another company's path can
     * never be picked up (the API only turns the company's own paths into URLs).
     */
    public static function designImageUpload(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->maxSize(2048)
            ->tap(static::browserImagePrecompression())
            ->saveUploadedFileUsing(static::optimizeImageUpload())
            ->disk(fn (): string => CompanyMedia::publicDiskName())
            ->directory(fn (?StorefrontSetting $record): string => CompanyMedia::publicDirectory('storefront/design', $record))
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->disabled(fn (?StorefrontSetting $record): bool => ! CompanyMedia::canResolve($record))
            ->imageEditor()
            ->downloadable()
            ->openable();
    }

    protected static function menuRepeater(string $name, string $label): Repeater
    {
        $companyId = fn (Get $get, ?StorefrontSetting $record): ?int => $get('../../company_id') ?: $record?->company_id;

        return Repeater::make($name)
            ->label($label)
            ->columnSpanFull()
            ->reorderable()
            ->collapsible()
            ->defaultItems(0)
            ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
            ->addActionLabel(__('Add menu item'))
            ->schema([
                ...BanglaCompanion::nested(TextInput::make('label')
                    ->required()
                    ->maxLength(40)),
                Select::make('type')
                    ->label(__('Link type'))
                    ->options([
                        'shop' => __('Shop all products'),
                        'category' => __('Category'),
                        'page' => __('Content page'),
                        'offers' => __('Offers'),
                        'track' => __('Track order'),
                        'account' => __('My account'),
                        'reseller' => __('Become a reseller'),
                        'custom' => __('Custom URL'),
                    ])
                    ->default('shop')
                    ->required()
                    ->live(),
                Select::make('category_id')
                    ->label(__('Category'))
                    ->visible(fn (Get $get): bool => $get('type') === 'category')
                    ->required(fn (Get $get): bool => $get('type') === 'category')
                    ->options(fn (Get $get, ?StorefrontSetting $record) => Category::withoutGlobalScopes()->withoutTrashed()
                        ->where('company_id', $companyId($get, $record))
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')),
                Select::make('page_id')
                    ->label(__('Page'))
                    ->visible(fn (Get $get): bool => $get('type') === 'page')
                    ->required(fn (Get $get): bool => $get('type') === 'page')
                    ->options(fn (Get $get, ?StorefrontSetting $record) => StorefrontPage::withoutGlobalScopes()->withoutTrashed()
                        ->where('company_id', $companyId($get, $record))
                        ->when($record, fn ($query) => $query->forSite($record))
                        ->where('is_published', true)
                        ->orderBy('title')
                        ->pluck('title', 'id')),
                TextInput::make('url')
                    ->label(__('Custom URL'))
                    ->visible(fn (Get $get): bool => $get('type') === 'custom')
                    ->required(fn (Get $get): bool => $get('type') === 'custom')
                    ->maxLength(500)
                    ->placeholder(__('https://example.com or /some-path')),
                Toggle::make('new_tab')
                    ->label(__('Open in new tab'))
                    ->default(false)
                    ->inline(false),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company']))
            ->columns([
                ImageColumn::make('logo')
                    ->label('')
                    ->state(fn (StorefrontSetting $record): ?string => CompanyMedia::publicUrl($record->logo, $record))
                    ->height(36)
                    ->square()
                    ->toggleable(),

                TextColumn::make('company.name')
                    ->label(__('Site'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (StorefrontSetting $record): string => $record->siteTypeLabel()),

                TextColumn::make('site_domain')
                    ->label(__('Domain'))
                    ->state(fn (StorefrontSetting $record): ?string => $record->siteDomain())
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query
                            ->where('nextjs_site_domain', 'like', "%{$search}%")
                            ->orWhereHas('company', fn (Builder $company): Builder => $company->where('domain', 'like', "%{$search}%")),
                    ))
                    ->placeholder('—')
                    ->description(fn (StorefrontSetting $record): string => $record->isNextjs()
                        ? ($record->nextjs_site_domain_verified ? __('Verified') : __('Not verified'))
                        : ($record->company?->domain_verified ? __('Verified') : __('Not verified'))),

                TextColumn::make('storefront_theme')
                    ->label(__('Theme'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => StorefrontThemeRegistry::themeOptions()[StorefrontThemeRegistry::normalizeTheme($state)])
                    ->description(fn (StorefrontSetting $record): string => StorefrontThemeRegistry::templateOptions($record->storefrontTheme())[$record->homepageTemplate()])
                    ->sortable(),

                TextColumn::make('is_published')
                    ->label(__('Published'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Published') : __('Draft'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('launch_readiness')
                    ->label(__('Launch Readiness'))
                    ->state(fn (StorefrontSetting $record): string => self::readinessSummary($record))
                    ->badge()
                    ->color(fn (StorefrontSetting $record): string => self::readinessColor($record))
                    ->description(fn (StorefrontSetting $record): ?string => self::missingSetup($record) ?: null),

                TextColumn::make('storefront_products_count')
                    ->label(__('Products'))
                    ->state(fn (StorefrontSetting $record): int => self::productCount($record))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('storefront_pages_count')
                    ->label(__('Pages'))
                    ->state(fn (StorefrontSetting $record): int => self::pageCount($record))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('missing_setup')
                    ->label(__('Missing Setup'))
                    ->state(fn (StorefrontSetting $record): string => self::missingSetup($record))
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('theme_color')
                    ->label(__('Theme colour'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('whatsapp_number')
                    ->label(__('WhatsApp'))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.storefront-settings.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-storefront-setting-card-cell']),
            ])
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
                ActionGroup::make([
                    Action::make('preview')
                        ->label(__('Preview'))
                        ->icon('heroicon-o-eye')
                        ->url(fn (StorefrontSetting $record): string => self::previewUrl($record))
                        ->openUrlInNewTab()
                        ->visible(fn (StorefrontSetting $record): bool => $record->isBlade()),
                    Action::make('openSite')
                        ->label(__('Open Site'))
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (StorefrontSetting $record): string => self::publicUrl($record))
                        ->openUrlInNewTab()
                        ->visible(fn (StorefrontSetting $record): bool => $record->isBlade() && filled($record->company?->domain)),
                    Action::make('openNextjsSite')
                        ->label(__('Open Next.js site'))
                        ->icon('heroicon-o-computer-desktop')
                        ->url(fn (StorefrontSetting $record): string => 'https://'.$record->nextjs_site_domain)
                        ->openUrlInNewTab()
                        ->visible(fn (StorefrontSetting $record): bool => $record->isNextjs() && filled($record->nextjs_site_domain)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No storefront sites yet'))
            ->emptyStateDescription(__('Create a Blade or Next.js site for a company.'));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $context = app(CompanyContext::class);

        if ($context->isAllCompanies()) {
            return $query;
        }

        if ($context->hasCompany()) {
            return $query->where(
                $query->getModel()->qualifyColumn('company_id'),
                $context->id(),
            );
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Whether a settings section (by its navigation key) belongs to this kind of
     * site: the Next.js switch and domain only exist on the Next.js site.
     * Everything else is shared by both kinds of site.
     */
    public static function sectionAppliesToSite(string $section, string $siteType): bool
    {
        return match ($section) {
            'nextjs_site', 'nextjs_design', 'nextjs_content' => $siteType === StorefrontSetting::SITE_NEXTJS,
            default => true,
        };
    }

    public static function readinessChecks(StorefrontSetting $record): array
    {
        return [
            'Published' => $record->is_published,
            'Domain added' => filled($record->siteDomain()),
            'Domain verified' => $record->isNextjs() ? (bool) $record->nextjs_site_domain_verified : (bool) $record->company?->domain_verified,
            'Logo uploaded' => filled($record->logo),
            'Hero slide added' => StorefrontSlide::withoutGlobalScopes()->withoutTrashed()
                ->where('company_id', $record->company_id)
                ->forSite($record)
                ->where('is_active', true)
                ->exists(),
            'SEO completed' => filled($record->meta_title) && filled($record->meta_description),
            'WhatsApp added' => filled($record->whatsapp_number),
            'Content pages' => self::pageCount($record) > 0,
            'Products visible' => self::productCount($record) > 0,
        ];
    }

    public static function readinessSummary(StorefrontSetting $record): string
    {
        $checks = self::readinessChecks($record);
        $passed = collect($checks)->filter()->count();

        return "{$passed}/".count($checks).' ready';
    }

    public static function readinessColor(StorefrontSetting $record): string
    {
        $checks = self::readinessChecks($record);
        $passed = collect($checks)->filter()->count();
        $total = count($checks);

        return match (true) {
            $passed === $total => 'success',
            $passed >= 6 => 'warning',
            default => 'danger',
        };
    }

    public static function missingSetup(StorefrontSetting $record): string
    {
        $missing = collect(self::readinessChecks($record))
            ->reject()
            ->keys()
            ->values();

        return $missing->isEmpty() ? 'Ready to launch' : $missing->implode(', ');
    }

    public static function productCount(StorefrontSetting $record): int
    {
        return Product::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $record->company_id)
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->count();
    }

    public static function pageCount(StorefrontSetting $record): int
    {
        return StorefrontPage::withoutGlobalScopes()->withoutTrashed()
            ->where('company_id', $record->company_id)
            ->forSite($record)
            ->where('is_published', true)
            ->count();
    }

    public static function previewUrl(StorefrontSetting $record): string
    {
        return route('storefront.preview.show', (string) $record->company?->slug);
    }

    public static function publicUrl(StorefrontSetting $record): string
    {
        return 'https://'.$record->company->domain;
    }

    protected static function contrastRule(Get $get, string $backgroundField, float $minimum, string $backgroundLabel): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $backgroundField, $minimum, $backgroundLabel): void {
            $ratio = StorefrontSetting::colorContrastRatio((string) $value, (string) $get($backgroundField));

            if ($ratio < $minimum) {
                $fail("Choose a color with at least {$minimum}:1 contrast against {$backgroundLabel}.");
            }
        };
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('storefront_settings') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('storefront_settings') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canEdit($record): bool
    {
        return SchemaFacade::hasTable('storefront_settings') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canDelete($record): bool
    {
        return SchemaFacade::hasTable('storefront_settings') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontSettings::route('/'),
            'create' => CreateStorefrontSetting::route('/create'),
            'edit' => EditStorefrontSetting::route('/{record}/edit'),
        ];
    }
}
