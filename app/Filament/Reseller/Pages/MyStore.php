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
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;
use Illuminate\Validation\Rules\Unique;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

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

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.reseller.pages.my-store';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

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
            'reseller_brand_color' => $reseller->reseller_brand_color,
            'reseller_about' => $reseller->reseller_about,
            'reseller_whatsapp' => $reseller->reseller_whatsapp,
            'reseller_phone' => $reseller->reseller_phone,
            'reseller_facebook' => $reseller->reseller_facebook,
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
                            ->infoTip(__('Shown at the top of your store. Leave it empty to use your business name.')),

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

                        ColorPicker::make('reseller_brand_color')
                            ->label(__('Your colour'))
                            ->infoTip(__('Leave it empty to keep the standard colour.')),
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
            'reseller_store_name' => filled($data['reseller_store_name'] ?? null) ? trim($data['reseller_store_name']) : null,
            'reseller_advance_enabled' => (bool) ($data['reseller_advance_enabled'] ?? $reseller->reseller_advance_enabled ?? true),
            'reseller_banner_image' => $this->uploadedPath($data['reseller_banner_image'] ?? null),
            'reseller_welcome_text' => $this->clean($data['reseller_welcome_text'] ?? null),
            'reseller_brand_color' => ResellerStoreSetup::color($data['reseller_brand_color'] ?? null),
            'reseller_about' => $this->clean($data['reseller_about'] ?? null),
            'reseller_whatsapp' => $this->clean($data['reseller_whatsapp'] ?? null),
            'reseller_phone' => $this->clean($data['reseller_phone'] ?? null),
            'reseller_facebook' => $this->clean($data['reseller_facebook'] ?? null),
            'reseller_company_name' => $this->clean($data['reseller_company_name'] ?? null),
            'reseller_company_address' => $this->clean($data['reseller_company_address'] ?? null),
            'reseller_company_email' => $this->clean($data['reseller_company_email'] ?? null),
            'reseller_company_license' => $this->clean($data['reseller_company_license'] ?? null),
        ]);

        Notification::make()
            ->title(__('Your store settings have been saved.'))
            ->success()
            ->send();
    }

    /**
     * A logo upload for the store header. The admin forms' own helpers check
     * the signed-in *staff user*'s company access, which a reseller (a
     * customer account) does not have, so this stores straight into the
     * portal company's public folder and records nothing in the Media Hub.
     */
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
