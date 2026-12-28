<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Filament\Reseller\Concerns\WarnsWhenStoreNotSetUp;
use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyStorageService;
use App\Services\ImageOptimizerService;
use App\Services\ResellerDomainDnsChecker;
use App\Services\ResellerSubdomainProbe;
use App\Support\ClipboardCopy;
use App\Support\CompanyMedia;
use App\Support\ResellerPixels;
use App\Support\Lang;
use App\Support\LogoPalette;
use App\Support\QrCodeSvg;
use App\Support\ResellerStoreSetup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Reseller portal Phase 5 (13_RESELLER_PORTAL_PLAN.md §3 row 6): the store's
 * URL slug and the shop name shown in its header. Per the owner's answer
 * (§2.1 Q3) the header shows only the reseller's own name/brand -- never the
 * company's -- so this name is what visitors see. Slug rules are the same as
 * the storefront's own "Your Store" page: letters, numbers, dashes and
 * underscores, unique within the company.
 */
class MyStore extends Page
{
    use ForApprovedResellers;
    use OptimizesUploadedImages;
    use WarnsWhenStoreNotSetUp;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.reseller.pages.my-store';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The colours found in the logo, shown as swatches under "Match my logo". Only the server sets it.
     *
     * @var list<string>
     */
    #[Locked]
    public array $logoPalette = [];

    public function getTitle(): string
    {
        return __('My Store');
    }

    public static function getNavigationLabel(): string
    {
        return __('My Store');
    }

    public function mount(): void
    {
        $reseller = $this->reseller();

        $this->form->fill([
            'reseller_slug' => $reseller->reseller_slug,
            'reseller_subdomain' => $reseller->reseller_subdomain,
            'reseller_custom_domain' => $reseller->reseller_custom_domain,
            'reseller_store_name' => $reseller->reseller_store_name,
            'reseller_advance_enabled' => (bool) ($reseller->reseller_advance_enabled ?? true),
            'reseller_company_name' => $reseller->reseller_company_name,
            'reseller_company_address' => $reseller->reseller_company_address,
            'reseller_company_email' => $reseller->reseller_company_email,
            'reseller_company_license' => $reseller->reseller_company_license,
            'reseller_logo' => $reseller->reseller_logo,
            'reseller_logo_dark' => $reseller->reseller_logo_dark,
            'reseller_banner_image' => $reseller->reseller_banner_image,
            'reseller_welcome_text' => $reseller->reseller_welcome_text,
            ...$this->storeColourState($reseller),
            'reseller_about' => $reseller->reseller_about,
            'reseller_whatsapp' => $reseller->reseller_whatsapp,
            'reseller_phone' => $reseller->reseller_phone,
            'reseller_facebook' => $reseller->reseller_facebook,
            'reseller_ga_measurement_id' => $reseller->reseller_ga_measurement_id,
            'reseller_meta_pixel_id' => $reseller->reseller_meta_pixel_id,
            'reseller_tiktok_pixel_id' => $reseller->reseller_tiktok_pixel_id,
            'reseller_share_text' => $reseller->reseller_share_text,
            'reseller_share_image' => $reseller->reseller_share_image,
        ]);
    }

    /**
     * Visit and Share as header buttons, as on the approved design (2026-11-06): both stay visible on a phone.
     * Share opens the phone's share sheet, or copies the link where there is none.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $storeUrl = $this->storeUrl();

        if ($storeUrl === null) {
            return [];
        }

        // Before the minimum setup is done both buttons only warn (owner request 2026-12-10).
        if (! $this->storeIsSetUp()) {
            return [
                Action::make('visitStore')
                    ->label(__('Visit store'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->extraAttributes(['data-header-pinned' => true])
                    ->action(fn () => $this->warnStoreNotSetUp()),
                Action::make('shareStore')
                    ->label(__('Share'))
                    ->icon(Heroicon::OutlinedShare)
                    ->color('gray')
                    ->extraAttributes(['data-header-pinned' => true])
                    ->action(fn () => $this->warnStoreNotSetUp()),
            ];
        }

        return [
            Action::make('visitStore')
                ->label(__('Visit store'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->url($storeUrl, shouldOpenInNewTab: true)
                ->extraAttributes(['data-header-pinned' => true]),
            Action::make('shareStore')
                ->label(__('Share'))
                ->icon(Heroicon::OutlinedShare)
                ->color('gray')
                ->extraAttributes(['data-header-pinned' => true, 'x-on:click' => 'if (navigator.share) { navigator.share({ url: '.Js::from($storeUrl)->toHtml().' }).catch(() => {}) } else { '.ClipboardCopy::alpineHandler($storeUrl, __('Copied to clipboard')).' }']),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $reseller = $this->reseller();

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Store details'))
                    ->schema([
                        TextInput::make('reseller_slug')
                            ->label(__('Store URL name'))
                            ->prefix(fn (): string => ($this->company()?->domain ?? '').'/store/')
                            ->required()
                            ->maxLength(255)
                            ->alphaDash()
                            ->unique(
                                table: 'customers',
                                column: 'reseller_slug',
                                ignorable: $reseller,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('company_id', $reseller->company_id),
                            )
                            ->infoTip(__('Only letters, numbers, dashes and underscores. If you change this, links you already shared will stop working.')),

                        TextInput::make('reseller_subdomain')
                            ->label(__('Store subdomain'))
                            ->visible(fn (): bool => (bool) $this->company()?->reseller_subdomains_enabled)
                            ->minLength(3)
                            ->maxLength(40)
                            ->regex('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/')
                            ->validationMessages(['regex' => __('Use lowercase letters, numbers and dashes only, and do not start or end with a dash.')])
                            ->notIn(fn (): array => $this->company()?->reservedResellerSubdomains() ?? Company::RESERVED_RESELLER_SUBDOMAINS)
                            ->unique(
                                table: 'customers',
                                column: 'reseller_subdomain',
                                ignorable: $reseller,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('company_id', $reseller->company_id),
                            )
                            ->suffix(fn (): string => '.'.$this->company()?->domain)
                            ->infoTip(__('Your store opens at this address. Leave it empty to keep using the long link. If you change it, links you already shared will stop working.')),

                        TextInput::make('reseller_custom_domain')
                            ->label(__('Your own domain'))
                            ->visible(fn (): bool => (bool) $this->company()?->reseller_custom_domains_enabled)
                            ->maxLength(190)
                            ->placeholder('myshop.com')
                            ->rules([
                                fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($reseller): void {
                                    $domain = Company::normalizeDomain((string) $value);

                                    if ($domain === null) {
                                        return;
                                    }

                                    if (! preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                                        $fail(__('Enter a domain like myshop.com.'));
                                    } elseif (Company::hostIsTakenByThePlatform($domain)) {
                                        $fail(__('This domain cannot be used.'));
                                    } elseif (Customer::withoutGlobalScopes()->where('reseller_custom_domain', $domain)->whereKeyNot($reseller->getKey())->exists()) {
                                        $fail(__('This domain is already used by another store.'));
                                    }
                                },
                            ])
                            ->infoTip(__('Optional. A domain you own, for example myshop.com. Save it, then point it to us as shown below and press Check DNS.')),

                        TextInput::make('reseller_store_name')
                            ->label(__('Store name'))
                            ->maxLength(255)
                            ->placeholder($reseller->business_name ?: $reseller->name)
                            // The StorX address was made from this name, so the reseller chose it once (2026-12-24).
                            ->disabled(filled($reseller->storx_label))
                            ->infoTip(filled($reseller->storx_label)
                                ? __('The name is final because your store address was made from it. Contact us if it needs a correction.')
                                : __('Shown at the top of your store. Leave it empty to use your business name.')),

                        // Only while the company asks for an advance in reseller stores at all.
                        Toggle::make('reseller_advance_enabled')
                            ->label(__('Ask new customers for an advance'))
                            ->visible(fn (): bool => (bool) $this->company()?->storefrontSetting?->reseller_store_advance_enabled)
                            ->infoTip(__('On: your customers pay the advance the company asks for before their order is placed (for example the delivery charge of a new customer). Off: your customers place the order without paying anything first. They can still choose to pay the whole order online.')),
                    ]),

                Section::make(__('Store look'))
                    ->infoTip(__('The banner and welcome text sit above your product list. Your colour is used for buttons and links.'))
                    ->schema([
                        $this->logoUpload('reseller_banner_image')
                            ->label(__('Banner'))
                            ->maxSize(2048)
                            ->infoTip(__('A wide picture (about 1200 x 400) shown above your products. Optional.')),

                        TextInput::make('reseller_welcome_text')
                            ->label(__('Welcome text'))
                            ->maxLength(300)
                            ->infoTip(__('One or two lines shown with the banner, for example "Quality gadgets, delivered to your door."')),

                        ...$this->storeColourFields(),
                    ]),

                Section::make(__('Footer'))
                    ->infoTip(__('Shown at the bottom of every page of your store. Until you fill it in, your store shows a plain footer with links that do nothing.'))
                    ->schema([
                        Textarea::make('reseller_about')
                            ->label(__('About your store'))
                            ->rows(3)
                            ->maxLength(500)
                            ->infoTip(__('A few lines about you and what you sell.')),

                        TextInput::make('reseller_whatsapp')
                            ->label(__('WhatsApp number'))
                            ->tel()
                            ->maxLength(40)
                            ->placeholder('01XXXXXXXXX')
                            ->infoTip(__('Customers tap it to chat with you.')),

                        TextInput::make('reseller_phone')
                            ->label(__('Phone number'))
                            ->tel()
                            ->maxLength(40)
                            ->placeholder('01XXXXXXXXX'),

                        TextInput::make('reseller_facebook')
                            ->label(__('Facebook page link'))
                            ->url()
                            ->maxLength(255)
                            ->placeholder('https://facebook.com/yourpage'),
                    ]),

                Section::make(__('Tracking'))
                    ->infoTip(__('Your own Google Analytics, Meta Pixel and TikTok Pixel for your store only: page views and completed orders are sent to them. Leave empty to use none.'))
                    ->schema([
                        TextInput::make('reseller_ga_measurement_id')
                            ->label(__('Google Analytics measurement ID'))
                            ->trim()
                            ->maxLength(20)
                            ->placeholder('G-XXXXXXXXXX')
                            ->rule('regex:/^G-[A-Z0-9]{4,}$/i')
                            ->infoTip(__('From your Google Analytics property, for example G-ABC123XYZ.')),

                        TextInput::make('reseller_meta_pixel_id')
                            ->label(__('Meta Pixel ID'))
                            ->trim()
                            ->maxLength(20)
                            ->placeholder('123456789012345')
                            ->rule('regex:/^\d{5,20}$/')
                            ->infoTip(__('Only the number, from your Meta Events Manager. This is the browser Pixel only.')),

                        $this->pixelInput('reseller_tiktok_pixel_id', ResellerPixels::TIKTOK)
                            ->label(__('TikTok Pixel ID'))
                            ->placeholder('CXXXXXXXXXXXXXXXXXXX'),
                    ]),

                Section::make(__('Company details'))
                    ->infoTip(__('Shown on your store\'s About us, Privacy policy and Contact us pages (the phone number comes from the Footer section above). Leave a box empty to leave that line out.'))
                    ->schema([
                        TextInput::make('reseller_company_name')
                            ->label(__('Company name'))
                            ->maxLength(255)
                            ->placeholder($reseller->business_name ?: $reseller->name)
                            ->infoTip(__('The name of the business behind your store. Leave it empty to use your business name.')),

                        Textarea::make('reseller_company_address')
                            ->label(__('Address'))
                            ->rows(2)
                            ->maxLength(500),

                        TextInput::make('reseller_company_email')
                            ->label(__('Email'))
                            ->email()
                            ->maxLength(255),

                        TextInput::make('reseller_company_license')
                            ->label(__('Trade licence no.'))
                            ->maxLength(120),
                    ]),

                Section::make(__('Link preview'))
                    ->infoTip(__('What people see when your store link is shared on Facebook, WhatsApp or Messenger. A product link shows the product instead.'))
                    ->collapsed()
                    ->schema([
                        TextInput::make('reseller_share_text')
                            ->label(__('Short description'))
                            ->maxLength(200),

                        $this->logoUpload('reseller_share_image')
                            ->label(__('Picture'))
                            ->maxSize(2048)
                            ->infoTip(__('About 1200 x 630. Leave it empty to use your banner or logo.')),
                    ]),

                Section::make(__('Logo'))
                    ->schema([
                        $this->logoUpload('reseller_logo')
                            ->label(__('Logo (light mode)'))
                            ->infoTip(__('Shown at the top of your store instead of the store name. A wide logo on a transparent background works best (about 400 x 100 px).')),

                        $this->logoUpload('reseller_logo_dark')
                            ->label(__('Logo (dark mode)'))
                            ->infoTip(__('Optional. A light-coloured version of your logo for visitors using dark mode. If empty, the light-mode logo is used.')),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $reseller = $this->reseller();
        $colour = $this->storeColourToSave($data, $reseller);

        $customDomain = $this->company()?->reseller_custom_domains_enabled
            ? Company::normalizeDomain($data['reseller_custom_domain'] ?? null)
            : $reseller->reseller_custom_domain;
        $domainChanged = $customDomain !== $reseller->reseller_custom_domain;
        $subdomain = $this->company()?->reseller_subdomains_enabled
            ? (filled($data['reseller_subdomain'] ?? null) ? strtolower(trim($data['reseller_subdomain'])) : null)
            : $reseller->reseller_subdomain;
        $subdomainChanged = $subdomain !== $reseller->reseller_subdomain;

        $reseller->update([
            'reseller_slug' => $data['reseller_slug'],
            'reseller_custom_domain' => $customDomain,
            // A new or changed domain has to be checked again before it goes live.
            'reseller_custom_domain_verified_at' => $domainChanged ? null : $reseller->reseller_custom_domain_verified_at,
            'reseller_subdomain' => $subdomain,
            // A new subdomain starts its set-up clock; the page then checks it until it opens.
            'reseller_subdomain_changed_at' => $subdomainChanged ? ($subdomain ? now() : null) : $reseller->reseller_subdomain_changed_at,
            'reseller_subdomain_live_at' => $subdomainChanged ? null : $reseller->reseller_subdomain_live_at,
            'reseller_logo' => $this->uploadedPath($data['reseller_logo'] ?? null),
            'reseller_logo_dark' => $this->uploadedPath($data['reseller_logo_dark'] ?? null),
            'reseller_store_name' => match (true) {
                filled($reseller->storx_label) => $reseller->reseller_store_name,
                default => $this->clean($data['reseller_store_name'] ?? null),
            },
            'reseller_advance_enabled' => (bool) ($data['reseller_advance_enabled'] ?? $reseller->reseller_advance_enabled ?? true),
            'reseller_banner_image' => $this->uploadedPath($data['reseller_banner_image'] ?? null),
            'reseller_welcome_text' => $this->clean($data['reseller_welcome_text'] ?? null),
            ...$colour,
            'reseller_about' => $this->clean($data['reseller_about'] ?? null),
            'reseller_whatsapp' => $this->clean($data['reseller_whatsapp'] ?? null),
            'reseller_phone' => $this->clean($data['reseller_phone'] ?? null),
            'reseller_facebook' => $this->clean($data['reseller_facebook'] ?? null),
            'reseller_ga_measurement_id' => filled($data['reseller_ga_measurement_id'] ?? null) ? strtoupper(trim($data['reseller_ga_measurement_id'])) : null,
            'reseller_meta_pixel_id' => $this->clean($data['reseller_meta_pixel_id'] ?? null),
            'reseller_tiktok_pixel_id' => $this->clean($data['reseller_tiktok_pixel_id'] ?? null),
            'reseller_share_text' => $this->clean($data['reseller_share_text'] ?? null),
            'reseller_share_image' => $this->uploadedPath($data['reseller_share_image'] ?? null),
            'reseller_company_name' => $this->clean($data['reseller_company_name'] ?? null),
            'reseller_company_address' => $this->clean($data['reseller_company_address'] ?? null),
            'reseller_company_email' => $this->clean($data['reseller_company_email'] ?? null),
            'reseller_company_license' => $this->clean($data['reseller_company_license'] ?? null),
        ]);

        Notification::make()
            ->title(__('Your store settings have been saved.'))
            ->success()
            ->send();

        if ($colour['reseller_color_mode'] === Customer::RESELLER_COLOR_LOGO && $colour['reseller_brand_color'] === null) {
            $this->warnNoLogoColours(filled($this->savedLogoPath($data)));
        }

        $this->logoPalette = $colour['reseller_logo_palette'] ?? [];
        $this->data['reseller_logo_swatch'] = $this->swatchFor($colour['reseller_brand_color'], $this->logoPalette);
    }

    /**
     * "Store colour" (storefront redesign, DESIGN.md §5.3): theme colour, one of the ready colours, an own colour,
     * or a colour taken from the logo. Whatever is chosen, the colour the store uses is saved in
     * reseller_brand_color, which is all the storefront reads.
     *
     * @return array<int, mixed>
     */
    protected function storeColourFields(): array
    {
        $mode = fn (Get $get): string => (string) ($get('reseller_color_mode') ?: Customer::RESELLER_COLOR_THEME);

        return [
            ToggleButtons::make('reseller_color_mode')
                ->label(__('Store colour'))
                ->options(Lang::map(Customer::RESELLER_COLOR_MODES))
                ->icons([
                    Customer::RESELLER_COLOR_THEME => Heroicon::OutlinedSwatch,
                    Customer::RESELLER_COLOR_PRESET => Heroicon::OutlinedSquares2x2,
                    Customer::RESELLER_COLOR_CUSTOM => Heroicon::OutlinedPaintBrush,
                    Customer::RESELLER_COLOR_LOGO => Heroicon::OutlinedPhoto,
                ])
                ->inline()
                ->default(Customer::RESELLER_COLOR_THEME)
                ->live()
                ->in(array_keys(Customer::RESELLER_COLOR_MODES))
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    // Theme colour means no own colour at all.
                    if ($state === Customer::RESELLER_COLOR_THEME) {
                        $set('reseller_brand_color', null);
                    }

                    if ($state === Customer::RESELLER_COLOR_LOGO && $this->logoPalette === []) {
                        $this->detectLogoColours();
                    }
                })
                ->infoTip(__('Theme colour keeps the standard colour of the store. Ready colour: tap one of our colours. Own colour: pick any colour. Match my logo: we take the colours from your logo.')),

            ViewField::make('reseller_color_preset')
                ->label(__('Ready colours'))
                ->view('filament.reseller.colour-swatches')
                ->viewData([
                    'swatches' => collect(Customer::RESELLER_COLOR_PRESETS)
                        ->map(fn (array $preset): array => ['label' => __($preset['label']), 'hex' => $preset['hex']])
                        ->all(),
                ])
                ->visible(fn (Get $get): bool => $mode($get) === Customer::RESELLER_COLOR_PRESET)
                ->required(fn (Get $get): bool => $mode($get) === Customer::RESELLER_COLOR_PRESET)
                ->in(array_keys(Customer::RESELLER_COLOR_PRESETS))
                ->validationMessages(['required' => __('Tap one of the colours.')])
                ->infoTip(__('Each of these colours is checked so that white text on it stays easy to read.')),

            ColorPicker::make('reseller_brand_color')
                ->label(__('Your colour'))
                ->visible(fn (Get $get): bool => $mode($get) === Customer::RESELLER_COLOR_CUSTOM)
                // Kept while hidden: a colour filled in without choosing a mode (an older form) still counts as own colour.
                ->dehydratedWhenHidden()
                ->infoTip(__('Leave it empty to keep the standard colour.')),

            ViewField::make('reseller_logo_swatch')
                ->label(__('Colours from your logo'))
                ->view('filament.reseller.colour-swatches')
                ->viewData(fn (): array => [
                    'swatches' => collect($this->logoPalette)
                        ->mapWithKeys(fn (string $hex): array => [$hex => ['label' => $hex, 'hex' => $hex]])
                        ->all(),
                    'emptyText' => __('No colours found yet. Save your logo in the Logo section, or press Detect again.'),
                ])
                ->visible(fn (Get $get): bool => $mode($get) === Customer::RESELLER_COLOR_LOGO)
                ->infoTip(__('We take these colours from your logo (the light-mode logo first). Tap the one you like; it is made a little darker if white text on it would be hard to read.')),

            Actions::make([
                Action::make('detectLogoColours')
                    ->label(__('Detect again'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->action(fn () => $this->detectLogoColours(notify: true)),
            ])->visible(fn (Get $get): bool => $mode($get) === Customer::RESELLER_COLOR_LOGO),
        ];
    }

    /**
     * The colour fields as the form opens. A store saved before modes existed has no mode: a colour then means
     * "own colour", none means "theme colour".
     *
     * @return array<string, mixed>
     */
    protected function storeColourState(Customer $reseller): array
    {
        $this->logoPalette = $this->cleanPalette($reseller->reseller_logo_palette);
        $mode = $reseller->resellerColorMode();
        $colour = ResellerStoreSetup::color($reseller->reseller_brand_color);

        return [
            'reseller_color_mode' => $mode,
            'reseller_brand_color' => $colour,
            'reseller_color_preset' => $mode === Customer::RESELLER_COLOR_PRESET ? $this->presetFor($colour) : null,
            'reseller_logo_swatch' => $mode === Customer::RESELLER_COLOR_LOGO ? $this->swatchFor($colour, $this->logoPalette) : null,
        ];
    }

    /**
     * What save() writes for the store colour.
     *
     * @param  array<string, mixed>  $data
     * @return array{reseller_color_mode: string, reseller_brand_color: ?string, reseller_logo_palette: ?array<int, string>}
     */
    protected function storeColourToSave(array $data, Customer $reseller): array
    {
        $mode = (string) ($data['reseller_color_mode'] ?? '');
        $mode = array_key_exists($mode, Customer::RESELLER_COLOR_MODES) ? $mode : Customer::RESELLER_COLOR_THEME;
        $palette = $this->cleanPalette($reseller->reseller_logo_palette);
        $logoPath = $this->savedLogoPath($data);

        // A palette belongs to the logo it was taken from.
        if ($logoPath !== (filled($reseller->reseller_logo) ? $reseller->reseller_logo : $reseller->reseller_logo_dark)) {
            $palette = [];
        }

        $colour = match ($mode) {
            Customer::RESELLER_COLOR_PRESET => Customer::RESELLER_COLOR_PRESETS[$data['reseller_color_preset'] ?? '']['hex'] ?? null,
            Customer::RESELLER_COLOR_CUSTOM => ResellerStoreSetup::color($data['reseller_brand_color'] ?? null),
            Customer::RESELLER_COLOR_LOGO => null,
            // Theme colour clears the picker as soon as it is chosen, so a colour still here was filled in
            // without choosing a mode: keep it as the reseller's own colour.
            default => ResellerStoreSetup::color($data['reseller_brand_color'] ?? null),
        };

        if ($mode === Customer::RESELLER_COLOR_THEME && $colour !== null) {
            $mode = Customer::RESELLER_COLOR_CUSTOM;
        }

        if ($mode === Customer::RESELLER_COLOR_LOGO) {
            $palette = LogoPalette::forPublicFile($logoPath, $this->company());
            $chosen = LogoPalette::normalise($data['reseller_logo_swatch'] ?? null);
            $colour = $chosen !== null && in_array($chosen, $palette, true) ? LogoPalette::readable($chosen) : LogoPalette::best($palette);
        }

        return [
            'reseller_color_mode' => $mode,
            'reseller_brand_color' => $colour,
            'reseller_logo_palette' => $palette === [] ? null : $palette,
        ];
    }

    /**
     * Reads the colours of the logo in the form (just uploaded or already saved) and shows them as swatches,
     * with the strongest one chosen. A palette of the saved logo is kept on the reseller at once; the store
     * colour itself only changes on Save.
     */
    public function detectLogoColours(bool $notify = false): void
    {
        $reseller = $this->reseller();
        [$palette, $hasLogo, $savedPath] = $this->paletteOfFormLogo();

        $this->logoPalette = $palette;
        $this->data['reseller_logo_swatch'] = $palette[0] ?? null;

        if ($palette !== [] && $savedPath !== null && $savedPath === (filled($reseller->reseller_logo) ? $reseller->reseller_logo : $reseller->reseller_logo_dark)) {
            $reseller->forceFill(['reseller_logo_palette' => $palette])->save();
        }

        if ($palette === []) {
            $this->warnNoLogoColours($hasLogo);

            return;
        }

        if ($notify) {
            Notification::make()
                ->title(count($palette) === 1
                    ? __('We found one colour in your logo. Press Save to use it.')
                    : __('We found :count colours in your logo. Tap one, then press Save.', ['count' => count($palette)]))
                ->success()
                ->send();
        }
    }

    /**
     * The colours of the light-mode logo in the form, else of the dark-mode one.
     *
     * @return array{0: list<string>, 1: bool, 2: ?string} the palette, whether there is a logo at all, the stored path read (null for a new upload)
     */
    protected function paletteOfFormLogo(): array
    {
        try {
            $state = $this->form->getRawState();
        } catch (Throwable) {
            $state = $this->data ?? [];
        }

        $hasLogo = false;

        foreach (['reseller_logo', 'reseller_logo_dark'] as $field) {
            foreach (Arr::wrap($state[$field] ?? null) as $file) {
                if (is_string($file) && str_starts_with($file, 'livewire-file:')) {
                    $file = TemporaryUploadedFile::unserializeFromLivewireRequest($file);
                }

                if ($file instanceof TemporaryUploadedFile) {
                    $hasLogo = true;

                    try {
                        $palette = LogoPalette::fromBinary((string) $file->get());
                    } catch (Throwable) {
                        $palette = [];
                    }

                    return [$palette, true, null];
                }

                if (is_string($file) && filled($file)) {
                    return [LogoPalette::forPublicFile($file, $this->company()), true, $file];
                }
            }
        }

        return [[], $hasLogo, null];
    }

    /** @param  array<string, mixed>  $data */
    protected function savedLogoPath(array $data): ?string
    {
        return $this->uploadedPath($data['reseller_logo'] ?? null) ?? $this->uploadedPath($data['reseller_logo_dark'] ?? null);
    }

    protected function warnNoLogoColours(bool $hasLogo): void
    {
        Notification::make()
            ->title($hasLogo
                ? __('We could not find clear colours in your logo, so your store keeps the theme colour for now.')
                : __('Upload your logo in the Logo section first, then press Save. Until then your store keeps the theme colour.'))
            ->warning()
            ->send();
    }

    /** @return list<string> */
    protected function cleanPalette(mixed $palette): array
    {
        return collect(is_array($palette) ? $palette : [])
            ->map(fn (mixed $hex): ?string => is_string($hex) ? LogoPalette::normalise($hex) : null)
            ->filter()
            ->unique()
            ->take(5)
            ->values()
            ->all();
    }

    protected function presetFor(?string $colour): ?string
    {
        foreach (Customer::RESELLER_COLOR_PRESETS as $key => $preset) {
            if ($preset['hex'] === $colour) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The logo swatch a saved colour came from (the swatch itself, or the one it was darkened from).
     *
     * @param  list<string>  $palette
     */
    protected function swatchFor(?string $colour, array $palette): ?string
    {
        if ($colour === null) {
            return null;
        }

        foreach ($palette as $hex) {
            if ($hex === $colour || LogoPalette::readable($hex) === $colour) {
                return $hex;
            }
        }

        return null;
    }

    /**
     * A logo upload for the store header. The admin forms' own helpers check
     * the signed-in *staff user*'s company access, which a reseller (a
     * customer account) does not have, so this stores straight into the
     * portal company's public folder and records nothing in the Media Hub.
     */
    /** One pixel id box: only the shape that platform gives out is accepted (it is written into a script). */
    protected function pixelInput(string $name, string $shape): TextInput
    {
        return TextInput::make($name)
            ->maxLength(40)
            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null)
            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($shape): void {
                if (filled($value) && preg_match($shape, trim((string) $value)) !== 1) {
                    $fail(__('This does not look like the right ID. Copy it exactly from the advertising account.'));
                }
            });
    }

    protected function logoUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            // A reseller is an outside account: no SVG (it can carry scripts) and no GIF.
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(1024)
            ->tap(static::browserCompactImagePrecompression())
            ->disk(fn (): string => CompanyMedia::publicDiskName())
            ->directory(fn (): string => app(CompanyStorageService::class)->publicDirectory($this->company(), 'reseller-logos'))
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->saveUploadedFileUsing(static fn (BaseFileUpload $component, TemporaryUploadedFile $file): ?string => app(ImageOptimizerService::class)->optimizeAndStore(
                $file,
                $component->getDirectory(),
                $component->getDiskName(),
                ImageOptimizerService::MAX_WIDTH_COMPACT,
                85,
            ))
            ->imageEditor()
            ->downloadable()
            ->openable();
    }

    protected function clean(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }

    protected function uploadedPath(mixed $state): ?string
    {
        if (is_array($state)) {
            $state = Arr::first($state);
        }

        return filled($state) ? (string) $state : null;
    }

    /** Re-checks the saved custom domain's DNS and, if it points to us, makes it live. */
    public function verifyDomain(): void
    {
        $reseller = $this->reseller()->fresh();
        $company = $this->company();

        if (! $company?->reseller_custom_domains_enabled || blank($reseller->reseller_custom_domain)) {
            return;
        }

        if (app(ResellerDomainDnsChecker::class)->pointsToUs($reseller->reseller_custom_domain, $company)) {
            $reseller->forceFill(['reseller_custom_domain_verified_at' => now()])->save();

            Notification::make()->title(__('Your domain is verified. Your store is now live there.'))->success()->send();

            return;
        }

        Notification::make()
            ->title(__('We could not see your domain pointing to us yet. DNS changes can take a few hours -- try again later.'))
            ->warning()
            ->send();
    }

    public function customDomainStatus(): ?array
    {
        $reseller = $this->reseller()->fresh();
        $company = $this->company();

        if (! $company?->reseller_custom_domains_enabled || blank($reseller->reseller_custom_domain)) {
            return null;
        }

        return [
            'domain' => $reseller->reseller_custom_domain,
            'verified' => $reseller->reseller_custom_domain_verified_at !== null,
            'target' => $company->domain,
        ];
    }

    /**
     * The chosen subdomain's set-up state for the status card: live, or still
     * being set up with the time it is expected to be ready (the countdown).
     *
     * @return array{host: string, url: string, live: bool, ready_at: ?string}|null
     */
    public function subdomainStatus(): ?array
    {
        $reseller = $this->reseller()->fresh();
        $host = $this->company()?->resellerSubdomainHost($reseller->reseller_subdomain);

        if ($host === null) {
            return null;
        }

        $live = $reseller->reseller_subdomain_live_at !== null || $reseller->reseller_subdomain_changed_at === null;

        return [
            'host' => $host,
            'url' => 'https://'.$host,
            'live' => $live,
            'ready_at' => $live ? null : $reseller->resellerSubdomainReadyAt()?->toIso8601String(),
        ];
    }

    /** Polled by the status card while the subdomain is being set up: marks it live once it opens over HTTPS. */
    public function checkSubdomain(): void
    {
        $reseller = $this->reseller()->fresh();
        $company = $this->company();
        $host = $company?->resellerSubdomainHost($reseller->reseller_subdomain);

        if ($host === null || $reseller->reseller_subdomain_live_at !== null || $reseller->reseller_subdomain_changed_at === null) {
            return;
        }

        if (app(ResellerSubdomainProbe::class)->isLive($host, $company)) {
            $reseller->forceFill(['reseller_subdomain_live_at' => now()])->save();

            Notification::make()->title(__('Your store address :host is live.', ['host' => $host]))->success()->send();
        }
    }

    public function storeUrl(): ?string
    {
        return $this->reseller()->resellerStoreUrl();
    }

    /** The store link as a QR code, for printing on a card or showing a walk-in customer. */
    public function storeQrCode(): ?string
    {
        $url = $this->storeUrl();

        return $url ? QrCodeSvg::dataUri($url) : null;
    }
}
