<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Resellers;
use App\Filament\Resources\StorefrontPaymentMethods\StorefrontPaymentMethodResource;
use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use App\Models\Company;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerNotificationService;
use App\Services\ResellerOwnCourierService;
use App\Services\ResellerSubdomainProbe;
use App\Services\ResellerTeamImpactService;
use App\Services\ResellerTeamLeaderService;
use App\Services\SmsTemplateService;
use App\Services\StorefrontNotificationService;
use App\Support\MoneyFormatter;
use App\Support\ResellerStorePages;
use App\Support\ResellerTerms;
use App\Support\YouTubeLink;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every setting of the reseller program for the current company in one place
 * (owner rule, 2026-10-06): the module and its domains (Super Admin only, as
 * before), the money rules, the storefront link, and the payment channels
 * resellers pay their own-courier advances into. These fields used to sit on
 * the company form and in Storefront Settings; they are edited only here now.
 */
class ResellerSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $cluster = Resellers::class;

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.reseller-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Reseller Settings');
    }

    public function getTitle(): string
    {
        return __('Reseller Settings');
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-reseller-settings-page'];
    }

    public static function canAccess(): bool
    {
        return SchemaFacade::hasTable('storefront_settings') && (Auth::user()?->canManageSettings() ?? false);
    }

    public function company(): ?Company
    {
        $context = app(CompanyContext::class);

        return $context->isAllCompanies() ? null : $context->company();
    }

    public function mount(): void
    {
        $company = $this->company();

        if (! $company) {
            return;
        }

        $setting = $company->storefrontSetting;

        $this->form->fill([
            'reseller_module_enabled' => (bool) $company->reseller_module_enabled,
            'reseller_subdomains_enabled' => (bool) $company->reseller_subdomains_enabled,
            'reseller_custom_domains_enabled' => (bool) $company->reseller_custom_domains_enabled,
            'storx_old_store_redirect' => (bool) $company->storx_old_store_redirect,
            'storx_checkout_verification_enabled' => (bool) $company->storx_checkout_verification_enabled,
            'storx_buyer_sms_enabled' => (bool) $company->storx_buyer_sms_enabled,
            'reseller_portal_domain' => $company->reseller_portal_domain,
            'reseller_subdomain_setup_minutes' => (int) ($setting?->reseller_subdomain_setup_minutes ?? 10),
            'reseller_cost_per_unit' => (float) ($setting?->reseller_cost_per_unit ?? 0),
            'reseller_packaging_cost_per_unit' => (float) ($setting?->reseller_packaging_cost_per_unit ?? 0),
            'reseller_return_charge' => (float) ($setting?->reseller_return_charge ?? 50),
            'reseller_min_withdrawal' => (float) ($setting?->reseller_min_withdrawal ?? 0),
            'reseller_payout_user_id' => $setting?->reseller_payout_user_id,
            'reseller_team_enabled' => (bool) ($setting?->reseller_team_enabled ?? false),
            'reseller_team_rate' => (float) ($setting?->reseller_team_rate ?? 10),
            'reseller_team_min_delivered_orders' => (int) ($setting?->reseller_team_min_delivered_orders ?? 50),
            'reseller_team_reapply_days' => (int) ($setting?->reseller_team_reapply_days ?? 30),
            'reseller_team_cookie_days' => (int) ($setting?->reseller_team_cookie_days ?? 30),
            'reseller_team_leader_own_premium' => $setting?->reseller_team_leader_own_premium === null ? null : (float) $setting->reseller_team_leader_own_premium,
            'reseller_team_rules' => $setting?->reseller_team_rules,
            'reseller_program_enabled' => (bool) ($setting?->reseller_program_enabled ?? true),
            'reseller_store_advance_enabled' => (bool) ($setting?->reseller_store_advance_enabled ?? false),
            'reseller_page_about' => $setting?->reseller_page_about,
            'reseller_page_privacy' => $setting?->reseller_page_privacy,
            'reseller_guide_enabled' => (bool) ($setting?->reseller_guide_enabled ?? true),
            'reseller_guide_intro' => $setting?->reseller_guide_intro,
            'reseller_guide_show_figures' => (bool) ($setting?->reseller_guide_show_figures ?? false),
            'reseller_guide_video_url' => $setting?->reseller_guide_video_url,
            'reseller_guide_payout_time' => $setting?->reseller_guide_payout_time,
            'reseller_guide_show_counts' => (bool) ($setting?->reseller_guide_show_counts ?? false),
            'reseller_guide_show_levels' => (bool) ($setting?->reseller_guide_show_levels ?? false),
            'reseller_guide_reviews' => $setting?->reseller_guide_reviews ?? [],
            'reseller_training_links' => $setting?->reseller_training_links ?? [],
            'reseller_guide_rules' => $setting?->reseller_guide_rules ?? [],
            'reseller_team_member_rules' => $setting?->reseller_team_member_rules ?? [],
            'reseller_announcement_enabled' => (bool) ($setting?->reseller_announcement_enabled ?? false),
            'reseller_announcement' => $setting?->reseller_announcement,
            'reseller_banner_image' => $setting?->reseller_banner_image,
            ...collect(ResellerNotificationService::COLUMNS)->mapWithKeys(fn (string $column): array => [$column => $setting?->{$column}])->all(),
            ...$this->paymentFormState($setting),
        ]);
    }

    /**
     * The own-courier payment fields: the ticked store methods and the
     * reseller-only rows (with their ids, so a second save updates them).
     *
     * @return array<string, mixed>
     */
    protected function paymentFormState(?StorefrontSetting $setting): array
    {
        return [
            'reseller_payment_method_ids' => $this->chosenStoreMethodIds($setting),
            'reseller_only_payment_methods' => StorefrontPaymentMethod::query()
                ->where('reseller_only', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (StorefrontPaymentMethod $method): array => [
                    'id' => $method->getKey(),
                    'name' => $method->name,
                    'account_number' => $method->account_number,
                    'instructions' => $method->instructions,
                    'is_active' => (bool) $method->is_active,
                ])
                ->all(),
        ];
    }

    /** The store's manual methods an admin can let resellers use (active, not reseller-only). */
    protected function storeMethods(): Collection
    {
        return StorefrontPaymentMethod::query()
            ->forStore()
            ->where('type', StorefrontPaymentMethod::TYPE_MANUAL)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * What is ticked: the saved choice, or every store method until the admin
     * has saved one (that is what resellers see until then).
     *
     * @return list<int>
     */
    protected function chosenStoreMethodIds(?StorefrontSetting $setting): array
    {
        $available = $this->storeMethods()->modelKeys();
        $chosen = $setting?->reseller_payment_method_ids;

        return $chosen === null ? array_map('intval', $available) : array_values(array_intersect($available, array_map('intval', $chosen)));
    }

    protected static function isSuperAdmin(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        $currency = fn (): string => $this->company()?->currency ?: 'BDT';

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()
                    ->contained(false)
                    ->extraAttributes(['class' => 'zz-form-tabs'])
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('Module and money'))
                            ->schema([
                                Section::make(__('Reseller module'))
                                    ->icon('heroicon-o-cog-6-tooth')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('Turns the reseller program on for this company and sets where resellers sign in and how their stores are reached. Super Admin only.'))
                                    ->schema([
                                        Toggle::make('reseller_module_enabled')
                                            ->label(__('Reseller module enabled'))
                                            ->infoTip(__('Lets this company approve resellers, who then get their own portal and store.')),
                                        Toggle::make('reseller_subdomains_enabled')
                                            ->label(__('Reseller subdomains enabled'))
                                            ->infoTip(__('Lets every approved reseller choose "name.<this company\'s domain>" for their store. Needs a wildcard DNS record (*.domain) and a wildcard SSL certificate on the server first -- see docs/deployment.md.')),
                                        Toggle::make('reseller_custom_domains_enabled')
                                            ->label(__('Reseller custom domains enabled'))
                                            ->infoTip(__('Lets every approved reseller connect their own domain (e.g. myshop.com) to their store. The server must issue SSL certificates on demand first (a Caddy proxy using /internal/tls-ask) -- see docs/deployment.md.')),
                                        Toggle::make('storx_old_store_redirect')
                                            ->label(__('Send old store links to StorX'))
                                            ->infoTip(__('For a reseller who has a StorX address: their old store address (name.<this company\'s domain> or /store/<name>) opens their StorX store instead (permanent redirect). Store pages and product pages move; a cart, checkout or order page in progress stays here. Turn it off to serve the old stores again at once.')),
                                        Toggle::make('storx_checkout_verification_enabled')
                                            ->label(__('Verify StorX store buyers by SMS'))
                                            ->infoTip(__('A buyer on a reseller\'s StorX store gets an SMS code before the order is taken. The stores accept one order a day from one number, a buyer stays with the store they first bought from for 180 days, and buyers can sign in to see their orders. Resellers can still place orders from their panel; while such an order has not arrived, that reseller\'s store takes no new order from the number and shows its order number. Check first that an SMS really arrives: while this is on, no store takes an order without the code. Each code is one SMS.'))
                                            ->rule(fn (): Closure => $this->storeSmsRule()),
                                        Toggle::make('storx_buyer_sms_enabled')
                                            ->label(__('Text StorX store customers about their orders'))
                                            ->infoTip(__('The customer of a reseller\'s store gets an SMS when their order is placed, confirmed, sent out, delivered and cancelled, in the store\'s name only, from a number sender. This includes orders a reseller placed from their panel. The wording is under Integrations → SMS Gateway → Message templates → Reseller store customers. Each message is paid from the company\'s SMS balance; a Bangla message usually counts as 2 SMS.'))
                                            ->rule(fn (): Closure => $this->storeSmsRule()),
                                        TextInput::make('reseller_subdomain_setup_minutes')
                                            ->label(__('Subdomain set-up time (minutes)'))
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->maxValue(1440)
                                            ->required()
                                            ->infoTip(__('After a reseller picks a subdomain, their My Store page counts down this long while the address is set up, and their store link switches to it once it opens over HTTPS (checked automatically) or this time has passed.')),
                                        TextInput::make('reseller_portal_domain')
                                            ->label(__('Reseller portal domain'))
                                            ->infoTip(__('Leave blank to use "reseller." + this company\'s own domain. Set this only for a fully separate domain (e.g. a dedicated reseller-only website).'))
                                            ->maxLength(255),
                                    ])->columns(['default' => 1, 'md' => 2])
                                    ->disabled(fn (): bool => ! static::isSuperAdmin()),

                                Section::make(__('Money rules'))
                                    ->icon('heroicon-o-banknotes')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('What resellers pay and can withdraw. Nothing here is shown on the public storefront.'))
                                    ->schema([
                                        TextInput::make('reseller_cost_per_unit')
                                            ->label(__('Reseller cost per unit'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->required()
                                            ->prefix($currency)
                                            ->infoTip(__("Added to a product's lowest wholesale tier price to get a reseller's cost. Resellers can sell at any price at or above that cost; the difference is their profit.")),
                                        TextInput::make('reseller_packaging_cost_per_unit')
                                            ->label(__('Packaging charge per piece (own courier)'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->required()
                                            ->prefix($currency)
                                            ->infoTip(__('Charged on orders a reseller sends with their own courier: this amount times the number of pieces. The reseller pays it in advance with the order.')),
                                        TextInput::make('reseller_return_charge')
                                            ->label(__('Return charge per order'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->required()
                                            ->prefix($currency)
                                            ->infoTip(__('Taken once from the reseller\'s deposit when one of their orders is returned (not when it is cancelled before delivery). Enter 0 for no charge. If the deposit holds less, it goes below zero and the reseller\'s next credits make it up.')),
                                        TextInput::make('reseller_min_withdrawal')
                                            ->label(__('Minimum reseller withdrawal'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->required()
                                            ->prefix($currency)
                                            ->infoTip(__('The smallest amount a reseller can request to withdraw from their delivered-order profit.')),
                                        Select::make('reseller_payout_user_id')
                                            ->label(__('Who pays the withdrawals'))
                                            ->options(fn (): array => $this->payoutUserOptions())
                                            ->searchable()
                                            ->placeholder(__('Nobody chosen'))
                                            ->infoTip(__('When a reseller asks to withdraw, a payout voucher is made for this person. They pay the reseller and approve the voucher, and the reseller\'s request then shows as paid. Only people who can verify and approve vouchers are listed. If nobody is chosen, the voucher goes to the first super admin.')),
                                    ])->columns(['default' => 1, 'md' => 2]),

                                Section::make(__('Own-courier advance payments'))
                                    ->icon('heroicon-o-truck')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('Resellers pay the advance of their own-courier orders into these channels. Tick the store\'s payment methods they may use, and add channels that exist only for resellers. The store\'s checkout never shows the reseller-only channels.'))
                                    ->schema([
                                        CheckboxList::make('reseller_payment_method_ids')
                                            ->label(__('Store payment methods resellers can use'))
                                            ->options(fn (): array => $this->storeMethods()
                                                ->mapWithKeys(fn (StorefrontPaymentMethod $method): array => [
                                                    $method->getKey() => trim($method->name.($method->account_number ? ' — '.$method->account_number : '')),
                                                ])
                                                ->all())
                                            ->columns(['default' => 1, 'sm' => 2])
                                            ->infoTip(__('Only active manual (send-money / bank) methods from the store\'s Payment Methods list. A method you add there later stays hidden from resellers until you tick it here.'))
                                            ->columnSpanFull(),
                                        Repeater::make('reseller_only_payment_methods')
                                            ->label(__('Reseller-only payment methods'))
                                            ->infoTip(__('Shown to resellers only. Changing the store\'s payment methods never changes these. A method that was already used for a payment is switched off instead of deleted.'))
                                            ->addActionLabel(__('Add reseller-only method'))
                                            ->reorderable()
                                            ->collapsible()
                                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                            ->default([])
                                            ->schema([
                                                Hidden::make('id'),
                                                TextInput::make('name')
                                                    ->label(__('Name'))
                                                    ->required()
                                                    ->maxLength(255)
                                                    ->placeholder(__('e.g. bKash (Reseller)')),
                                                TextInput::make('account_number')
                                                    ->label(__('Send-money / account number'))
                                                    ->required()
                                                    ->maxLength(255),
                                                Textarea::make('instructions')
                                                    ->label(__('Instructions'))
                                                    ->rows(2)
                                                    ->maxLength(500)
                                                    ->columnSpanFull(),
                                                Toggle::make('is_active')
                                                    ->label(__('Active'))
                                                    ->default(true),
                                            ])
                                            ->columns(['default' => 1, 'sm' => 2])
                                            ->columnSpanFull(),
                                        Text::make(fn (): HtmlString => $this->paymentMethodsSummary()),
                                    ]),
                            ]),
                        Tab::make(__('Team'))
                            ->schema([
                                Section::make(__('Team'))
                                    ->icon('heroicon-o-user-group')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('Resellers with enough delivered orders can become team leaders and bring new resellers in. A member of a team buys at the company\'s price plus the team rate, and that difference is the leader\'s once the order is delivered; the company gets the same as from any reseller. Only new applicants join a team: resellers you already have, and orders already placed, do not change.'))
                                    ->schema([
                                        Toggle::make('reseller_team_enabled')
                                            ->label(__('Team leader program on'))
                                            ->infoTip(__('Off: nobody can apply or join, and team members buy at the company\'s price from the next order. Shares already booked stay.'))
                                            ->live(),
                                        TextInput::make('reseller_team_rate')
                                            ->label(__('Team rate'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->step(0.01)
                                            ->suffix('%')
                                            ->required()
                                            ->infoTip(__('Added to the company\'s price for a team member. At 10%, a product of 200 costs the member 220 and the leader gets 20. A new rate counts for new orders only.')),
                                        TextInput::make('reseller_team_min_delivered_orders')
                                            ->label(__('Delivered orders needed to apply'))
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(100000)
                                            ->required()
                                            ->infoTip(__('The reseller\'s own delivered orders; their team\'s orders are not counted.')),
                                        TextInput::make('reseller_team_reapply_days')
                                            ->label(__('Days before applying again'))
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(3650)
                                            ->required()
                                            ->infoTip(__('How long a reseller waits after a turned-down application to become a leader.')),
                                        TextInput::make('reseller_team_cookie_days')
                                            ->label(__('Days a referral link is remembered'))
                                            ->integer()
                                            ->minValue(1)
                                            ->maxValue(365)
                                            ->required()
                                            ->infoTip(__('A visitor who opens a leader\'s link and applies within this many days still sees that leader in the form. The last link opened counts.')),
                                        TextInput::make('reseller_team_leader_own_premium')
                                            ->label(__('What a leader pays on their own purchases'))
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(fn (Get $get): float => (float) $get('reseller_team_rate'))
                                            ->step(0.01)
                                            ->suffix('%')
                                            ->placeholder(__('Not decided'))
                                            ->infoTip(__('Only for a leader who is in another leader\'s team: this much is added to what they buy themselves and goes to the leader who brought them in. Their own team\'s share is all theirs. 0 means they buy at the company\'s price. While it is empty, a member of a team cannot be approved as a leader.')),
                                        Actions::make([$this->teamEffectAction()])->key('teamEffect')->columnSpanFull(),
                                        Textarea::make('reseller_team_rules')
                                            ->label(__('Rules a leader accepts'))
                                            ->rows(10)
                                            ->maxLength(20000)
                                            ->placeholder(fn (Get $get): string => ResellerTeamLeaderService::suggestedRules((float) $get('reseller_team_rate')))
                                            ->infoTip(__('Shown before applying, and each application keeps the text and version that was accepted. Leave it empty to use the built-in text shown in grey.'))
                                            ->columnSpanFull(),
                                        $this->termsRepeater('reseller_team_member_rules')
                                            ->label(__('Team terms a new member accepts'))
                                            ->infoTip(__('Shown to someone who applies through a leader\'s link or code, together with the reseller terms. Leave it empty to show the standard team terms.')),
                                        $this->standardTermsActions('reseller_team_member_rules', fn (Company $company): array => ResellerTerms::standardTeam()),
                                    ])->columns(['default' => 1, 'md' => 2]),
                            ]),
                        Tab::make(__('Website'))
                            ->schema([
                                Section::make(__('Storefront'))
                                    ->icon('heroicon-o-shopping-bag')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->schema([
                                        Toggle::make('reseller_program_enabled')
                                            ->label(__('Show reseller program'))
                                            ->infoTip(__('Off hides "Become a reseller" from the storefront\'s account menu and footer. The reseller pages keep working at their direct URL — only the links are hidden.')),
                                        Toggle::make('reseller_store_advance_enabled')
                                            ->label(__('Ask for an advance in resellers\' stores'))
                                            ->infoTip(__('Off (the default): a customer ordering from a reseller\'s store never has to pay an advance, and the new-customer delivery advance, pre-order advance and risk advance notices are not shown there. On: the same advance rules as your own store apply in reseller stores, and each reseller can still switch it off for their own store from My Store. A customer who chooses to pay the whole order online can always do so.')),
                                        StorefrontSettingResource::designImageUpload('reseller_banner_image', __('Website banner button'))
                                            ->infoTip(__('The picture the website\'s footer shows as the "Become a reseller" button. Leave it empty for the standard "Reselling Program" banner. A wide picture works best, about 3:1 (for example 1080 × 360).')),
                                    ]),

                                Section::make(__('Reseller store pages'))
                                    ->infoTip(__('The wording of the About us and Privacy policy pages that every reseller\'s store has. Each reseller\'s own company details (from their My Store page) are put in: write :company, :store, :address, :phone, :email and :license where they belong. Leave a box empty to use the built-in text. Contact us shows only the reseller\'s details.'))
                                    ->schema([
                                        Textarea::make('reseller_page_about')
                                            ->label(__('About us wording'))
                                            ->rows(5)
                                            ->maxLength(5000)
                                            ->placeholder(fn (): string => ResellerStorePages::suggestedWording(ResellerStorePages::ABOUT)),
                                        Textarea::make('reseller_page_privacy')
                                            ->label(__('Privacy policy wording'))
                                            ->rows(10)
                                            ->maxLength(10000)
                                            ->placeholder(fn (): string => ResellerStorePages::suggestedWording(ResellerStorePages::PRIVACY))
                                            ->infoTip(__('Separate paragraphs with a blank line.')),
                                    ]),

                                Section::make(__('Reseller guide page'))
                                    ->icon('heroicon-o-book-open')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    // info-tip:keep (live link to the guide page address)
                                    ->description(fn (): HtmlString => $this->guideDescription())
                                    ->schema([
                                        Toggle::make('reseller_guide_enabled')
                                            ->label(__('Show the reseller guide'))
                                            ->infoTip(__('The front page of the reseller portal address: it explains how the program works and lists your rules, with buttons to apply or sign in, and ends with the website\'s footer. The storefront\'s "Become a reseller" link opens it while it is on; off, the address goes straight to the sign-in page.')),
                                        Toggle::make('reseller_guide_show_figures')
                                            ->label(__('Show money figures on the guide'))
                                            ->infoTip(__('Shows the minimum withdrawal, the packaging and return charges and the level amounts on the guide. Reseller costs are never shown.')),
                                        Toggle::make('reseller_guide_show_counts')
                                            ->label(__('Show reseller and delivery numbers'))
                                            ->infoTip(__('Shows how many resellers are approved now and how many reseller orders were delivered, counted from your own records.')),
                                        Toggle::make('reseller_guide_show_levels')
                                            ->label(__('Show reseller levels'))
                                            ->infoTip(__('Lists your reseller levels on the guide, with their return charge and smallest withdrawal while money figures are shown.')),
                                        TextInput::make('reseller_guide_video_url')
                                            ->label(__('Video link (YouTube)'))
                                            ->infoTip(__('A YouTube video that shows how your reseller program works. It plays on the guide. Leave blank to show none.'))
                                            ->url()
                                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                                if (filled($value) && YouTubeLink::id((string) $value) === null) {
                                                    $fail(__('Enter a YouTube video link.'));
                                                }
                                            })
                                            ->maxLength(500),
                                        TextInput::make('reseller_guide_payout_time')
                                            ->label(__('How long a payout takes'))
                                            ->infoTip(__('Shown on the guide as you write it, for example the number of working days. Write only what you can keep. Leave blank to say nothing.'))
                                            ->maxLength(120),
                                        Textarea::make('reseller_guide_intro')
                                            ->label(__('Introduction'))
                                            ->infoTip(__('The text under the guide\'s heading. Leave blank for the standard introduction.'))
                                            ->rows(3)
                                            ->maxLength(1000)
                                            ->columnSpanFull(),
                                        $this->termsRepeater('reseller_guide_rules')
                                            ->label(__('Rules and regulations'))
                                            ->infoTip(__('Your reseller terms and conditions, in this order. They show on the reseller guide under "Rules and regulations" and in the pop-up of the application form, where an applicant ticks that they agree. Leave it empty to show the standard terms.')),
                                        $this->standardTermsActions('reseller_guide_rules', fn (Company $company): array => ResellerTerms::standardReseller($company, $company->storefrontSetting)),
                                        Repeater::make('reseller_guide_reviews')
                                            ->label(__('What resellers say'))
                                            ->infoTip(__('Real words of your own resellers, shown on the guide with their name. Ask before you publish someone\'s name. With none, the part is left out.'))
                                            ->addActionLabel(__('Add review'))
                                            ->reorderable()
                                            ->collapsible()
                                            ->defaultItems(0)
                                            ->maxItems(12)
                                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                            ->schema([
                                                TextInput::make('name')
                                                    ->label(__('Name'))
                                                    ->required()
                                                    ->maxLength(100),
                                                TextInput::make('shop')
                                                    ->label(__('Shop or district (optional)'))
                                                    ->maxLength(100),
                                                Textarea::make('text')
                                                    ->label(__('Review'))
                                                    ->required()
                                                    ->rows(3)
                                                    ->maxLength(500),
                                            ])
                                            ->columnSpanFull(),
                                    ])->columns(['default' => 1, 'md' => 2]),
                            ]),
                        Tab::make(__('Portal and SMS'))
                            ->schema([
                                Section::make(__('Training and tips'))
                                    ->icon('heroicon-o-academic-cap')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('Links every approved reseller sees on their dashboard, for example a selling video or a written guide. With none, the part is left out.'))
                                    ->schema([
                                        Repeater::make('reseller_training_links')
                                            ->hiddenLabel()
                                            ->addActionLabel(__('Add link'))
                                            ->reorderable()
                                            ->defaultItems(0)
                                            ->maxItems(12)
                                            ->schema([
                                                TextInput::make('title')
                                                    ->label(__('Title'))
                                                    ->required()
                                                    ->maxLength(150),
                                                TextInput::make('url')
                                                    ->label(__('Link'))
                                                    ->required()
                                                    ->url()
                                                    ->startsWith(['https://', 'http://'])
                                                    ->maxLength(500),
                                            ])
                                            ->columns(['default' => 1, 'md' => 2])
                                            ->columnSpanFull(),
                                    ]),

                                Section::make(__('Portal announcement'))
                                    ->icon('heroicon-o-megaphone')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('A notice every approved reseller sees at the top of their dashboard, for example a holiday closing or a price change. Turn it off to hide it without losing the text.'))
                                    ->schema([
                                        Toggle::make('reseller_announcement_enabled')
                                            ->label(__('Show the announcement'))
                                            ->live(),
                                        Textarea::make('reseller_announcement')
                                            ->label(__('Announcement'))
                                            ->rows(3)
                                            ->maxLength(500)
                                            ->required(fn (Get $get): bool => (bool) $get('reseller_announcement_enabled'))
                                            ->columnSpanFull(),
                                    ]),

                                Section::make(__('SMS to resellers'))
                                    ->icon('heroicon-o-chat-bubble-left-right')
                                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                                    ->infoTip(__('Write the text of each SMS a reseller gets, or leave a box empty to send the built-in text shown in grey. SMS goes through the SMS gateway in Settings → Integrations, and numbers that opted out are skipped. You can use the words shown under each box; they are replaced with the reseller\'s own details. The messages about a reseller\'s orders (placed, confirmed, shipped, delivered...) are written in Integrations → SMS Gateway → Message templates → Resellers.'))
                                    ->schema(collect(ResellerNotificationService::COLUMNS)
                                        ->map(fn (string $column, string $event): Textarea => Textarea::make($column)
                                            ->label($this->messageLabel($event))
                                            ->placeholder(ResellerNotificationService::suggestedWording($event, $this->builtInLanguage()))
                                            // info-tip:keep (the words to type into the box: the user needs them in view while writing, as the section text says)
                                            ->helperText(__('Words you can use: :words', ['words' => implode(' ', ResellerNotificationService::placeholders()[$event])]))
                                            ->rows(2)
                                            ->maxLength(300)
                                            ->columnSpanFull())
                                        ->values()
                                        ->all()),
                            ]),
                    ]),
            ]);
    }

    protected function paymentMethodsSummary(): HtmlString
    {
        $company = $this->company();
        $methods = $company ? app(ResellerOwnCourierService::class)->paymentMethods($company) : collect();
        $warning = $methods->isEmpty()
            ? '<p class="mb-2">'.e(__('No payment method is available to resellers yet: they cannot place own-courier orders until one is chosen or added.')).'</p>'
            : '';

        return new HtmlString($warning.'<p><a class="text-primary-600 underline" href="'.e(StorefrontPaymentMethodResource::getUrl()).'">'.e(__('Manage payment methods')).'</a></p>');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('useSuggestedMessages')
                ->label(__('Fill empty SMS texts with suggested wording'))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->visible(fn (): bool => $this->company() !== null)
                ->action(fn () => $this->useSuggestedMessages()),
            Action::make('checkSubdomainSetup')
                ->label(__('Test subdomain setup'))
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->visible(fn (): bool => filled($this->company()?->domain))
                ->action(fn () => $this->testSubdomainSetup()),
            Action::make('saveChanges')
                ->label(__('Save changes'))
                ->icon(Heroicon::OutlinedCheck)
                ->action(fn () => $this->save())
                ->keyBindings(['mod+s'])
                ->visible(fn (): bool => $this->company() !== null),
        ];
    }

    /**
     * What the rate typed above would do, before it is saved (21_RESELLER_TEAM_REFERRAL_PLAN.md §9): the team price of
     * some products, and the last days' orders with that rate on top. Nothing is written.
     */
    protected function teamEffectAction(): Action
    {
        $money = fn (mixed $state): string => MoneyFormatter::currency((float) $state, $this->company()?->currency ?: 'BDT');

        return Action::make('teamEffect')
            ->label(__('See what this rate does'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->visible(fn (): bool => $this->company() !== null)
            ->modalHeading(fn (Get $get): string => __('Team rate :rate%', ['rate' => MoneyFormatter::number((float) $get('reseller_team_rate'))]))
            ->schema(function (Get $get) use ($money): array {
                $effect = app(ResellerTeamImpactService::class);
                $percent = min(100.0, max(0.0, (float) $get('reseller_team_rate')));
                $last = $effect->lastDays($this->company(), $percent);

                return [
                    Section::make(__('What a team member pays'))
                        ->infoTip(__('The products resellers bought most in the last :days days. The company gets the same from every reseller; only the team member pays more, and the leader gets the difference.', ['days' => ResellerTeamImpactService::DAYS]))
                        ->schema([
                            RepeatableEntry::make('teamEffectProducts')
                                ->hiddenLabel()
                                ->state($effect->products($this->company(), $percent))
                                ->placeholder(__('No product has a wholesale rate yet.'))
                                ->table([
                                    TableColumn::make(__('Product')),
                                    TableColumn::make(__('Company gets')),
                                    TableColumn::make(__('Member pays')),
                                    TableColumn::make(__('Leader\'s share')),
                                ])
                                ->schema([
                                    TextEntry::make('name')->label(__('Product')),
                                    TextEntry::make('company')->label(__('Company gets'))->formatStateUsing($money),
                                    TextEntry::make('team')->label(__('Member pays'))->formatStateUsing($money),
                                    TextEntry::make('share')->label(__('Leader\'s share'))->formatStateUsing($money),
                                ]),
                        ]),
                    Section::make(__('Resellers\' delivered orders of the last :days days', ['days' => ResellerTeamImpactService::DAYS]))
                        ->infoTip(__('As if every one of these orders had come from a team member. Resellers you already have do not join a team, so this only shows the size of the effect.'))
                        ->schema([
                            TextEntry::make('teamEffectOrders')->label(__('Orders'))->state($last['orders'])->numeric(),
                            TextEntry::make('teamEffectCost')->label(__('Company gets (no change)'))->state($money($last['cost'])),
                            TextEntry::make('teamEffectAdded')->label(__('Members would have earned less'))->state($money($last['added'])),
                            TextEntry::make('teamEffectBelow')->label(__('Sold below the team price'))->state(__(':count of :total products', ['count' => $last['below'], 'total' => $last['lines']])),
                        ])->columns(2),
                ];
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    /** The staff who may pay a reseller's withdrawal: active, with access to this company and the right to verify and approve vouchers. */
    protected function payoutUserOptions(): array
    {
        $companyId = (int) $this->company()?->getKey();

        return User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user): bool => $user->canVerifyVoucher() && $user->canApproveVoucher() && $user->canAccessCompany($companyId))
            ->mapWithKeys(fn (User $user): array => [$user->getKey() => $user->name])
            ->all();
    }

    /** The label of one SMS message box. */
    protected function messageLabel(string $event): string
    {
        return match ($event) {
            ResellerNotificationService::EVENT_APPROVED => __('When an application is approved'),
            ResellerNotificationService::EVENT_APPLICATION_REJECTED => __('When an application is turned down'),
            ResellerNotificationService::EVENT_PAYOUT_REJECTED => __('When a withdrawal is turned down'),
            ResellerNotificationService::EVENT_PROFIT_PAYABLE => __('When a profit becomes payable'),
            ResellerNotificationService::EVENT_BALANCE_TAKEN => __('When the cost of an order is taken from the balance'),
            ResellerNotificationService::EVENT_BALANCE_RETURNED => __('When the cost of an order is given back to the balance'),
            default => __('When a withdrawal is paid'),
        };
    }

    /**
     * Puts suggested wording into the SMS boxes that are still empty. It is only a draft in the
     * form: nothing is saved or sent until the admin presses Save, and wording already written is kept.
     */
    protected function useSuggestedMessages(): void
    {
        foreach (ResellerNotificationService::COLUMNS as $event => $column) {
            if (blank($this->data[$column] ?? null)) {
                $this->data[$column] = ResellerNotificationService::suggestedWording($event);
            }
        }

        Notification::make()
            ->title(__('Suggested wording added'))
            ->body(__('Read and change it if you like, then press Save changes.'))
            ->success()
            ->send();
    }

    /** A switch that sends SMS to store customers needs a gateway, and a sender that is not the company's name. */
    protected function storeSmsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value) {
                return;
            }

            $notifications = app(StorefrontNotificationService::class);
            $setting = $this->company()?->storefrontSetting;

            if (! $setting || ! $notifications->smsConfigured($setting)) {
                $fail(__('Set up the SMS gateway first, then turn this on.'));
            } elseif ($notifications->storeSender($notifications->workingGateway($setting)) === null) {
                $fail(__('Your SMS sender ID is a name, which the customer would see above the store\'s message. Enter a number in Integrations → SMS Gateway → Sender number for reseller stores, save, then turn this on.'));
            }
        };
    }

    /** The language of the grey built-in texts: Bangla for a masking sender ID, else the site's language. */
    protected function builtInLanguage(): string
    {
        $company = $this->company();
        $templates = app(SmsTemplateService::class);

        return $templates->languageFor($company ? $templates->gatewayFor((int) $company->getKey()) : null);
    }

    /**
     * Opens a made-up name under the company's domain the way a visitor of a
     * reseller's store would: it must resolve to this server (the wildcard
     * DNS record) and open over HTTPS (the wildcard certificate). Tells the
     * admin which of the two is still missing.
     */
    protected function testSubdomainSetup(): void
    {
        $company = $this->company();

        if (! $company || blank($company->domain)) {
            return;
        }

        $host = 'setup-test-'.Str::lower(Str::random(6)).'.'.$company->domain;
        $result = app(ResellerSubdomainProbe::class)->diagnose($host, $company);

        $notification = match ($result['status']) {
            'ok' => Notification::make()->success()
                ->title(__('Subdomains open over HTTPS'))
                ->body(__(':host opened with a valid SSL certificate, so new reseller store addresses will work.', ['host' => $host])),
            'dns' => Notification::make()->danger()
                ->title(__('Subdomains do not reach this server yet'))
                ->body(__(':host does not resolve to this server. Add a DNS record for *.:domain that points at the server (DNS only, not proxied), then test again; DNS changes can take a few minutes.', ['host' => $host, 'domain' => $company->domain])),
            default => Notification::make()->danger()
                ->title(__('Subdomains resolve but HTTPS does not work'))
                ->body(__(':host resolves to this server, but opening it over HTTPS failed (:detail). A wildcard SSL certificate for *.:domain is needed.', ['host' => $host, 'domain' => $company->domain, 'detail' => $result['detail'] ?? '-'])),
        };

        $notification->persistent()->send();
    }

    protected function guideDescription(): HtmlString
    {
        $text = e(__('What a new reseller reads before applying.'));
        $host = $this->company()?->resellerPortalHost();

        if ($host === null) {
            return new HtmlString($text.' '.e(__('It goes live once the reseller module is on and the company has a domain.')));
        }

        $url = request()->getScheme().'://'.$host.'/';

        return new HtmlString($text.' <a class="text-primary-600 underline" href="'.e($url).'" target="_blank" rel="noopener">'.e($url).'</a>');
    }

    /**
     * Keeps the ticked store methods and syncs the reseller-only rows: rows
     * are updated in place, new ones created, and a removed one is deleted
     * unless a payment already points at it (then it is only switched off).
     *
     * @param  array<string, mixed>  $data
     */
    protected function savePaymentMethods(StorefrontSetting $setting, array $data): void
    {
        $items = collect($data['reseller_only_payment_methods'] ?? [])->values();
        $names = $items->map(fn (array $item): string => mb_strtolower(trim((string) $item['name'])));

        if ($names->count() !== $names->unique()->count()) {
            throw ValidationException::withMessages(['data.reseller_only_payment_methods' => __('Two reseller-only payment methods cannot have the same name.')]);
        }

        $setting->forceFill([
            'reseller_payment_method_ids' => array_values($this->storeMethods()
                ->whereIn('id', array_map('intval', $data['reseller_payment_method_ids'] ?? []))
                ->modelKeys()),
        ])->save();

        $existing = StorefrontPaymentMethod::query()->where('reseller_only', true)->get()->keyBy('id');
        $kept = [];

        foreach ($items as $position => $item) {
            $attributes = [
                'name' => trim((string) $item['name']),
                'account_number' => trim((string) $item['account_number']),
                'instructions' => filled($item['instructions'] ?? null) ? trim($item['instructions']) : null,
                'is_active' => (bool) ($item['is_active'] ?? true),
                'sort_order' => $position,
            ];
            $method = $existing->get((int) ($item['id'] ?? 0));

            if ($method) {
                $method->update($attributes);
            } else {
                $method = StorefrontPaymentMethod::query()->create($attributes + [
                    'company_id' => $setting->company_id,
                    'type' => StorefrontPaymentMethod::TYPE_MANUAL,
                    'reseller_only' => true,
                ]);
            }

            $kept[] = $method->getKey();
        }

        foreach ($existing->except($kept) as $method) {
            if (StorefrontPayment::query()->where('storefront_payment_method_id', $method->getKey())->exists()) {
                $method->update(['is_active' => false]);
            } else {
                // Removed from this list by the editor, not deleted with a Delete button: gone for good, so the name is free again.
                $method->forceDelete();
            }
        }

        $this->form->fill([...$this->data, ...$this->paymentFormState($setting)]);
    }

    public function save(): void
    {
        $company = $this->company();

        abort_unless($company !== null, 404);

        $data = $this->form->getState();

        if (static::isSuperAdmin()) {
            $domain = Company::normalizeDomain($data['reseller_portal_domain'] ?? null);

            if ($domain !== null && Company::query()->withoutGlobalScopes()->where('reseller_portal_domain', $domain)->whereKeyNot($company->getKey())->exists()) {
                throw ValidationException::withMessages(['data.reseller_portal_domain' => __('Another company already uses this domain.')]);
            }

            $company->forceFill([
                'reseller_module_enabled' => (bool) $data['reseller_module_enabled'],
                'reseller_subdomains_enabled' => (bool) $data['reseller_subdomains_enabled'],
                'reseller_custom_domains_enabled' => (bool) $data['reseller_custom_domains_enabled'],
                'storx_old_store_redirect' => (bool) ($data['storx_old_store_redirect'] ?? false),
                'storx_checkout_verification_enabled' => (bool) ($data['storx_checkout_verification_enabled'] ?? false),
                'storx_buyer_sms_enabled' => (bool) ($data['storx_buyer_sms_enabled'] ?? false),
                'reseller_portal_domain' => $domain,
            ])->save();
        }

        $setting = $company->storefrontSetting ?? StorefrontSetting::query()->create(['company_id' => $company->getKey(), 'site_type' => StorefrontSetting::SITE_BLADE]);

        if (static::isSuperAdmin()) {
            $setting->reseller_subdomain_setup_minutes = (int) $data['reseller_subdomain_setup_minutes'];
        }

        $teamRules = filled($data['reseller_team_rules'] ?? null) ? trim($data['reseller_team_rules']) : null;

        // A new text is a new version, so an application always says which rules were accepted.
        if ($teamRules !== $setting->reseller_team_rules) {
            $setting->reseller_team_rules_version = (int) ($setting->reseller_team_rules_version ?? 1) + 1;
        }

        $setting->forceFill([
            'reseller_team_enabled' => (bool) $data['reseller_team_enabled'],
            'reseller_team_rate' => round((float) $data['reseller_team_rate'], 2),
            'reseller_team_min_delivered_orders' => (int) $data['reseller_team_min_delivered_orders'],
            'reseller_team_reapply_days' => (int) $data['reseller_team_reapply_days'],
            'reseller_team_cookie_days' => (int) $data['reseller_team_cookie_days'],
            'reseller_team_leader_own_premium' => filled($data['reseller_team_leader_own_premium'] ?? null) ? round((float) $data['reseller_team_leader_own_premium'], 2) : null,
            'reseller_team_rules' => $teamRules,
            'reseller_cost_per_unit' => round((float) $data['reseller_cost_per_unit'], 2),
            'reseller_packaging_cost_per_unit' => round((float) $data['reseller_packaging_cost_per_unit'], 2),
            'reseller_return_charge' => round((float) $data['reseller_return_charge'], 2),
            'reseller_min_withdrawal' => round((float) $data['reseller_min_withdrawal'], 2),
            'reseller_payout_user_id' => filled($data['reseller_payout_user_id'] ?? null) ? (int) $data['reseller_payout_user_id'] : null,
            'reseller_program_enabled' => (bool) $data['reseller_program_enabled'],
            'reseller_store_advance_enabled' => (bool) ($data['reseller_store_advance_enabled'] ?? false),
            'reseller_page_about' => filled($data['reseller_page_about'] ?? null) ? trim($data['reseller_page_about']) : null,
            'reseller_page_privacy' => filled($data['reseller_page_privacy'] ?? null) ? trim($data['reseller_page_privacy']) : null,
            'reseller_guide_enabled' => (bool) $data['reseller_guide_enabled'],
            'reseller_guide_intro' => filled($data['reseller_guide_intro'] ?? null) ? trim($data['reseller_guide_intro']) : null,
            'reseller_guide_show_figures' => (bool) $data['reseller_guide_show_figures'],
            'reseller_guide_video_url' => filled($data['reseller_guide_video_url'] ?? null) ? trim($data['reseller_guide_video_url']) : null,
            'reseller_guide_payout_time' => filled($data['reseller_guide_payout_time'] ?? null) ? trim($data['reseller_guide_payout_time']) : null,
            'reseller_guide_show_counts' => (bool) ($data['reseller_guide_show_counts'] ?? false),
            'reseller_guide_show_levels' => (bool) ($data['reseller_guide_show_levels'] ?? false),
            'reseller_guide_reviews' => collect($data['reseller_guide_reviews'] ?? [])
                ->map(fn (array $review): array => ['name' => trim((string) ($review['name'] ?? '')), 'shop' => filled($review['shop'] ?? null) ? trim($review['shop']) : null, 'text' => trim((string) ($review['text'] ?? ''))])
                ->filter(fn (array $review): bool => $review['name'] !== '' && $review['text'] !== '')
                ->values()
                ->all(),
            'reseller_training_links' => collect($data['reseller_training_links'] ?? [])
                ->map(fn (array $link): array => ['title' => trim((string) ($link['title'] ?? '')), 'url' => trim((string) ($link['url'] ?? ''))])
                ->filter(fn (array $link): bool => $link['title'] !== '' && $link['url'] !== '')
                ->values()
                ->all(),
            'reseller_announcement_enabled' => (bool) ($data['reseller_announcement_enabled'] ?? false),
            'reseller_announcement' => filled($data['reseller_announcement'] ?? null) ? trim($data['reseller_announcement']) : null,
            'reseller_banner_image' => filled($banner = Arr::first(Arr::wrap($data['reseller_banner_image'] ?? null))) ? $banner : null,
            ...collect(ResellerNotificationService::COLUMNS)
                ->mapWithKeys(fn (string $column): array => [$column => filled($data[$column] ?? null) ? trim($data[$column]) : null])
                ->all(),
            'reseller_guide_rules' => $this->cleanTerms($data['reseller_guide_rules'] ?? []),
            'reseller_team_member_rules' => $this->cleanTerms($data['reseller_team_member_rules'] ?? []),
        ])->save();

        $this->savePaymentMethods($setting, $data);

        Notification::make()->title(__('Reseller settings saved'))->success()->send();
    }

    /** A list of terms: a heading each, with its details. */
    protected function termsRepeater(string $name): Repeater
    {
        return Repeater::make($name)
            ->addActionLabel(__('Add rule'))
            ->reorderable()
            ->collapsible()
            ->defaultItems(0)
            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
            ->schema([
                TextInput::make('title')
                    ->label(__('Rule'))
                    ->required()
                    ->maxLength(200),
                Textarea::make('body')
                    ->label(__('Details (optional)'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->columnSpanFull();
    }

    /**
     * Puts the standard terms into an empty list, so they can be changed instead of typed again.
     *
     * @param  Closure(Company): list<array{title: string, body: string}>  $standard
     */
    protected function standardTermsActions(string $name, Closure $standard): Actions
    {
        return Actions::make([
            Action::make($name.'_standard')
                ->label(__('Edit the standard terms'))
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->action(function (Set $set) use ($name, $standard): void {
                    if (! $company = $this->company()) {
                        return;
                    }

                    $set($name, collect($standard($company))
                        ->mapWithKeys(fn (array $rule): array => [(string) Str::uuid() => $rule])
                        ->all());
                }),
        ])
            ->key($name.'Standard')
            ->visible(fn (Get $get): bool => blank($get($name)))
            ->columnSpanFull();
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rules
     * @return list<array{title: string, body: ?string}>
     */
    protected function cleanTerms(array $rules): array
    {
        return collect($rules)
            ->map(fn (array $rule): array => ['title' => trim((string) ($rule['title'] ?? '')), 'body' => filled($rule['body'] ?? null) ? trim($rule['body']) : null])
            ->filter(fn (array $rule): bool => $rule['title'] !== '')
            ->values()
            ->all();
    }
}
