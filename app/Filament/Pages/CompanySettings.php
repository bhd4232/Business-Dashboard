<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\CompanyManagement;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\DynamicColorService;
use App\Support\BangladeshDistricts;
use App\Support\CompanyMedia;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class CompanySettings extends Page
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $cluster = CompanyManagement::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Company Settings';

    protected static ?string $navigationLabel = 'Company Settings';

    protected string $view = 'filament.pages.company-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public ?int $companyId = null;

    public function mount(CompanySettingsService $settings): void
    {
        if (app(CompanyContext::class)->isAllCompanies()) {
            return;
        }

        $company = $this->selectedCompany();
        $this->companyId = (int) $company->getKey();
        $profile = $settings->profile($company);

        $this->form->fill([
            'name' => $profile['name'],
            'logo' => $profile['logo'],
            'dark_logo' => $profile['dark_logo'],
            'favicon' => $profile['favicon'] ?? null,
            'address' => $profile['address'],
            'phone' => $profile['phone'],
            'email' => $profile['email'],
            'currency' => $profile['currency'],
            'timezone' => $profile['timezone'],
            'date_format' => $profile['date_format'],
            'invoice_prefix' => $profile['invoice_prefix'],
            'dashboard_color' => $profile['dashboard_color'],
            'dashboard_color_foreground' => $profile['dashboard_color_foreground'],
            'invoice' => $settings->invoice($company),
            'purchase_documents' => $settings->purchaseDocuments($company),
            'shipping' => [
                'inside' => $profile['shipping_zones']['inside'] ?? [],
                'outside' => $profile['shipping_zones']['outside'] ?? [],
                'suburb' => $profile['shipping_zones']['suburb'] ?? [],
            ],
        ]);
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $context = app(CompanyContext::class);

        if (! $user?->canManageSettings()) {
            return false;
        }

        if ($context->isAllCompanies()) {
            return $user->isSuperAdmin();
        }

        $company = $context->company();

        return (bool) ($company && $user->canAccessCompany((int) $company->getKey()));
    }

    public function hasSelectedCompany(): bool
    {
        return $this->companyId !== null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewCompanies')
                ->label(__('View companies'))
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->color('gray')
                ->url(route('filament.admin.company-management.resources.companies.index')),
            Action::make('saveChanges')
                ->label(__('Save changes'))
                ->icon(Heroicon::OutlinedCheck)
                ->submit('save')
                ->formId('company-settings-form')
                ->keyBindings(['mod+s'])
                ->visible(fn (): bool => $this->hasSelectedCompany()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()
                    ->contained(false)
                    ->extraAttributes(['class' => 'zz-form-tabs'])
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('Profile and brand'))
                            ->schema([
                                Section::make(__('Business Profile'))
                                    ->infoTip(__('Identity and regional defaults for the currently selected company.'))
                                    ->schema([
                                        TextInput::make('name')
                                            ->label(__('Company name'))
                                            ->required()
                                            ->maxLength(120),
                                        TextInput::make('email')
                                            ->email()
                                            ->maxLength(120),
                                        TextInput::make('phone')
                                            ->tel()
                                            ->maxLength(60),
                                        TextInput::make('currency')
                                            ->required()
                                            ->maxLength(12)
                                            ->suffix('৳')
                                            ->infoTip(__('Currency code, for example BDT (Tk).')),
                                        // One timezone and one date style for the whole app (owner rule 2026-12-17): shown, not chosen here.
                                        Select::make('timezone')
                                            ->options($this->timezoneOptions())
                                            ->disabled()
                                            ->dehydrated()
                                            ->infoTip(__('Set once for the whole app in the server configuration (APP_TIMEZONE and APP_DATE_FORMAT), so every screen, report and message shows the same local time and date style.'))
                                            ->required()
                                            ->searchable(),
                                        Select::make('date_format')
                                            ->label(__('Date format'))
                                            ->options($this->dateFormatOptions())
                                            ->disabled()
                                            ->dehydrated()
                                            ->required(),
                                        Textarea::make('address')
                                            ->rows(3)
                                            ->maxLength(500)
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(2),

                                Section::make(__('Branding'))
                                    ->infoTip(__('Company-specific logos used in the ERP, storefront, invoices, and PDF exports.'))
                                    ->schema([
                                        $this->logoUpload('logo', 'Light logo'),
                                        $this->logoUpload('dark_logo', 'Dark logo'),
                                        $this->logoUpload('favicon', 'Favicon')
                                            ->infoTip(__('Small square icon shown in the browser tab of the ERP. Recommended: 64x64px or larger square PNG.')),
                                    ])
                                    ->columns(2),

                                Section::make(__('Dashboard Color'))
                                    ->infoTip(__('The company\'s default colour for the admin panel: primary buttons, links and highlights. The button text option keeps white or dark text readable on that colour.'))
                                    ->schema([
                                        ColorPicker::make('dashboard_color')
                                            ->label(__('Default color'))
                                            ->default(DynamicColorService::DEFAULT_COLOR)
                                            ->live(onBlur: true)
                                            ->required(),
                                        Select::make('dashboard_color_foreground')
                                            ->label(__('Button text color'))
                                            ->options([
                                                DynamicColorService::FOREGROUND_AUTO => __('Auto — white on dark, dark on light'),
                                                DynamicColorService::FOREGROUND_WHITE => __('White'),
                                                DynamicColorService::FOREGROUND_DARK => __('Dark'),
                                            ])
                                            ->default(DynamicColorService::FOREGROUND_AUTO)
                                            ->native(false)
                                            ->required()
                                            ->infoTip(__('The text colour on company-coloured buttons. Auto compares the colour brightness and picks white or dark for the strongest contrast.')),
                                    ])
                                    ->columns(2),
                            ]),
                        Tab::make(__('Invoice and documents'))
                            ->schema([
                                Section::make(__('Invoice Settings'))
                                    ->infoTip(__('These values apply only to the selected company and are used for its invoice number, print view, PDF, and courier cut-slip.'))
                                    ->schema([
                                        TextInput::make('invoice_prefix')
                                            ->label(__('Invoice prefix'))
                                            ->infoTip(__('Uppercase letters, numbers, and hyphens only. It must be unique across companies.'))
                                            ->required()
                                            ->minLength(2)
                                            ->maxLength(20)
                                            ->rule('regex:/^[A-Za-z0-9-]+$/')
                                            ->rule(fn () => Rule::unique('companies', 'invoice_prefix')->ignore($this->selectedCompany()->getKey()))
                                            ->dehydrateStateUsing(fn (?string $state): string => Str::upper(trim((string) $state))),
                                        TextInput::make('invoice.hotline')
                                            ->label(__('Header hotline'))
                                            ->tel()
                                            ->maxLength(60),
                                        TextInput::make('invoice.support_hotline')
                                            ->label(__('Footer hotline'))
                                            ->tel()
                                            ->maxLength(60),
                                        TextInput::make('invoice.facebook_url')
                                            ->label(__('Facebook page URL'))
                                            ->url()
                                            ->maxLength(255),
                                        TextInput::make('invoice.facebook_label')
                                            ->label(__('Facebook page label'))
                                            ->maxLength(120),
                                        TextInput::make('invoice.whatsapp')
                                            ->label(__('WhatsApp number'))
                                            ->tel()
                                            ->maxLength(60),
                                        TextInput::make('invoice.website')
                                            ->label(__('Website'))
                                            ->maxLength(255),
                                        TextInput::make('invoice.thank_you')
                                            ->label(__('Thank-you message'))
                                            ->maxLength(255)
                                            ->columnSpanFull(),
                                        Toggle::make('invoice.show_images')
                                            ->label(__('Show product images')),
                                        Toggle::make('invoice.show_weight')
                                            ->label(__('Show product weight')),
                                        Toggle::make('invoice.show_barcode')
                                            ->label(__('Show invoice barcode')),
                                        Toggle::make('invoice.show_slip')
                                            ->label(__('Show courier cut-slip')),
                                    ])
                                    ->columns(2),

                                Section::make(__('Purchase Documents'))
                                    ->infoTip(__('Default wording for the Purchase module\'s printed PI / CI / Packing List. A purchase can override these per document; when left blank there, these company-wide defaults print instead.'))
                                    ->schema([
                                        Textarea::make('purchase_documents.pi_payment_terms')
                                            ->label(__('PI — Payment Terms'))
                                            ->rows(3)
                                            ->columnSpanFull(),
                                        Textarea::make('purchase_documents.ci_terms_conditions')
                                            ->label(__('CI — Terms & Conditions'))
                                            ->rows(5)
                                            ->columnSpanFull(),
                                        Textarea::make('purchase_documents.pl_certification_note')
                                            ->label(__('Packing List — Certification Note'))
                                            ->infoTip(__('Supports {country_of_origin}, {pi_number}, and {pi_date} placeholders, filled in from each purchase.'))
                                            ->rows(4)
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(1),
                            ]),
                        Tab::make(__('Shipping Zones'))
                            ->schema([
                                Section::make(__('Shipping Zones'))
                                    ->infoTip(__('Select the districts/areas used to match company-specific delivery fees. A customer address is matched against the selected names.'))
                                    ->schema([
                                        $this->areaSelect('shipping.inside', 'Inside areas', BangladeshDistricts::options()),
                                        $this->areaSelect('shipping.outside', 'Outside areas', BangladeshDistricts::options()),
                                        $this->areaSelect('shipping.suburb', 'Suburb areas', BangladeshDistricts::suburbOptions())
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(2),
                            ]),
                    ]),
            ]);
    }

    public function save(CompanySettingsService $settings): void
    {
        $company = $this->selectedCompany();
        $state = $this->form->getState();

        $settings->save([
            'name' => $state['name'],
            'logo' => $state['logo'] ?? null,
            'dark_logo' => $state['dark_logo'] ?? null,
            'favicon' => $state['favicon'] ?? null,
            'address' => $state['address'] ?? null,
            'phone' => $state['phone'] ?? null,
            'email' => $state['email'] ?? null,
            'currency' => $state['currency'],
            'timezone' => $state['timezone'],
            'date_format' => $state['date_format'],
            'invoice_prefix' => $state['invoice_prefix'],
            'dashboard_color' => $state['dashboard_color'],
            'dashboard_color_foreground' => $state['dashboard_color_foreground'],
            'shipping_zones' => [
                'inside' => $this->normalizeAreas(data_get($state, 'shipping.inside')),
                'outside' => $this->normalizeAreas(data_get($state, 'shipping.outside')),
                'suburb' => $this->normalizeAreas(data_get($state, 'shipping.suburb')),
            ],
        ], $company);
        $settings->saveInvoice((array) ($state['invoice'] ?? []), $company);
        $settings->savePurchaseDocuments((array) ($state['purchase_documents'] ?? []), $company);

        Notification::make()
            ->title(__('Company settings saved'))
            ->body(__('Profile and invoice settings were saved for :company.', ['company' => $company->name]))
            ->success()
            ->send();
    }

    public function timezoneOptions(): array
    {
        return [\App\Support\LocalTime::zone() => \App\Support\LocalTime::zone()];
    }

    public function dateFormatOptions(): array
    {
        return [\App\Support\LocalTime::dateFormat() => \App\Support\LocalTime::date(now())];
    }

    protected function logoUpload(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->maxSize(2048)
            ->tap(static::browserCompactImagePrecompression())
            ->disk(fn (): string => CompanyMedia::publicDiskName())
            ->directory(fn (): string => CompanyMedia::publicDirectory('company', $this->selectedCompany()))
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
            ->hintAction(static::selectFromMediaHubAction(fn (): Company => $this->selectedCompany()))
            ->imageEditor()
            ->openable()
            ->downloadable();
    }

    protected function selectedCompany(): Company
    {
        $contextCompany = app(CompanyContext::class)->company();

        abort_unless($contextCompany !== null, 404, 'Select a company before opening Company Settings.');

        if ($this->companyId === null) {
            $company = $contextCompany;
        } else {
            abort_unless(
                (int) $contextCompany->getKey() === $this->companyId,
                409,
                'The selected company changed. Reload Company Settings before saving.',
            );

            $company = Company::query()->findOrFail($this->companyId);
        }

        $user = Auth::user();
        abort_unless($user?->canManageSettings() && $user->canAccessCompany((int) $company->getKey()), 403);

        return $company;
    }

    /** @param array<string, string> $options */
    protected function areaSelect(string $name, string $label, array $options): Select
    {
        return Select::make($name)
            ->label($label)
            ->options($options)
            ->multiple()
            ->searchable()
            ->preload()
            ->hintAction(
                Action::make("{$name}SelectAll")
                    ->label(__('Select all'))
                    ->link()
                    ->action(fn (Set $set) => $set($name, array_keys($options))),
            );
    }

    /** @return list<string> */
    protected function normalizeAreas(mixed $areas): array
    {
        return collect((array) $areas)
            ->map(fn (mixed $area): string => trim((string) $area))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
