<?php

namespace App\Support\Menu;

use App\Filament\Clusters\Investments;
use App\Filament\Clusters\Settings;
use App\Filament\Pages;
use App\Filament\Resources;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Support\MailApp;
use App\Support\ModuleGuard;
use ArrayObject;
use Closure;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Resource;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * The admin menu (owner approved the redesign mockup 2026-12-26): a short sidebar instead of one row for every page.
 *
 * Each sidebar entry is a section. Its pages are tabs on top of the page, rarely used ones sit under "More", and the
 * settings pages are cards on the Settings page. Only the arrangement lives here: every page keeps its address and its
 * own canAccess(). A new admin page or resource must be added to a section (AdminMenuTest fails otherwise).
 */
final class AdminMenu
{
    public const DAILY = 'Daily work';

    public const MONEY = 'Money and accounts';

    public const ONLINE = 'Online';

    /**
     * Opened from somewhere else (the user menu), never from the sidebar.
     *
     * @var list<class-string>
     */
    public const OUTSIDE_THE_MENU = [Pages\AndroidAppUpdate::class];

    /** A page opened from another page, not from the tabs: that page's tab stays marked while it is open. */
    private const OPENED_FROM = [
        Pages\ImageProviderSettings::class => Pages\Integrations::class,
        Pages\VideoProviderSettings::class => Pages\Integrations::class,
        Pages\PromptEnhancerSettings::class => Pages\Integrations::class,
        Pages\ExpenseScanSettings::class => Pages\Integrations::class,
        Resources\UserRoles\UserRoleResource::class => Resources\Users\UserResource::class,
    ];

    /** Pages shown side by side before the rest move under "More". */
    public const PAGES_IN_A_ROW = 7;

    private const REQUEST_KEY = 'zz.admin-menu.section';

    private const ANSWERS_KEY = 'zz.admin-menu.answers';

    /** @var list<MenuSection>|null */
    private static ?array $sections = null;

    /** @return list<MenuSection> */
    public static function sections(): array
    {
        return self::$sections ??= [
            new MenuSection('home', 'Home', 'heroicon-o-home', null, [
                new MenuTab('Today', [Pages\Dashboard::class]),
                new MenuTab('All figures', [Pages\AllFigures::class]),
            ]),

            new MenuSection('inbox', 'Inbox', 'heroicon-o-chat-bubble-left-right', self::DAILY, [
                new MenuTab('Chat', [Pages\Inbox::class]),
                new MenuTab('Email', [Pages\EmailInbox::class]),
                new MenuTab('Leads', [Resources\Leads\LeadResource::class, Resources\FormLeads\FormLeadResource::class]),
                new MenuTab('Follow-up', [
                    Pages\NeedsAttention::class,
                    Pages\SalesFollowUps::class,
                    Pages\ToChase::class,
                    Pages\WhatsAppSalesList::class,
                    Resources\ChatLabels\ChatLabelResource::class,
                    Pages\UnansweredQuestions::class,
                ]),
                new MenuTab('Broadcasts', [Resources\Broadcasts\BroadcastResource::class], more: true),
                new MenuTab('Staff sheets', [Resources\StaffSheets\StaffSheetResource::class], more: true),
            ]),

            new MenuSection('sales', 'Sales', 'heroicon-o-shopping-cart', self::DAILY, [
                new MenuTab('Orders', [Resources\Orders\OrderResource::class]),
                new MenuTab('Customers', [Resources\Customers\CustomerResource::class]),
                new MenuTab('Quotations', [Resources\Quotations\QuotationResource::class]),
                new MenuTab('Payments', [Resources\CustomerPayments\CustomerPaymentResource::class]),
            ]),

            new MenuSection('delivery', 'Delivery', 'heroicon-o-truck', self::DAILY, [
                new MenuTab('Courier', [
                    Pages\CourierMerchantDashboard::class,
                    Resources\CourierBookings\CourierBookingResource::class,
                    Resources\CourierReturns\CourierReturnResource::class,
                    Pages\CourierPaymentHistory::class,
                    Resources\CourierStatusLogs\CourierStatusLogResource::class,
                    Resources\CourierWebhookLogs\CourierWebhookLogResource::class,
                ]),
                new MenuTab('Scan', [Pages\ScanParcels::class, Pages\ScanReturns::class]),
                new MenuTab('Handover', [Pages\CourierHandoverSheet::class]),
                new MenuTab('Risk check', [
                    Pages\FraudChecker::class,
                    Resources\CustomerRiskProfiles\CustomerRiskProfileResource::class,
                    Resources\CustomerRiskReviews\CustomerRiskReviewResource::class,
                    Resources\CustomerRiskEvents\CustomerRiskEventResource::class,
                    Resources\CustomerBlacklists\CustomerBlacklistResource::class,
                ]),
            ]),

            new MenuSection('products', 'Products & stock', 'heroicon-o-cube', self::DAILY, [
                new MenuTab('Products', [Resources\Products\ProductResource::class]),
                new MenuTab('Stock', [
                    Pages\StockDesk::class,
                    Pages\WarehouseStockReport::class,
                    Resources\StockMovements\StockMovementResource::class,
                    Pages\WarehouseTransferHistory::class,
                ]),
                new MenuTab('Categories', [Resources\Categories\CategoryResource::class]),
                new MenuTab('Warehouses', [Resources\Warehouses\WarehouseResource::class]),
                new MenuTab('Shared Stock Pools', [Resources\StockPools\StockPoolResource::class], more: true),
            ]),

            new MenuSection('purchasing', 'Purchasing', 'heroicon-o-shopping-bag', self::DAILY, [
                new MenuTab('Purchases', [
                    Resources\Purchases\PurchaseResource::class,
                    Resources\Containers\ContainerResource::class,
                    Resources\Shipments\ShipmentResource::class,
                ]),
                new MenuTab('Goods Receipts', [Resources\PurchaseReceipts\PurchaseReceiptResource::class]),
                new MenuTab('Suppliers', [
                    Resources\Suppliers\SupplierResource::class,
                    Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource::class,
                ]),
                new MenuTab('Payments', [Resources\SupplierPayments\SupplierPaymentResource::class]),
                new MenuTab('Supplier Orders', [
                    Resources\SupplierOrders\SupplierOrderResource::class,
                    Resources\SupplierImports\SupplierImportResource::class,
                ], more: true),
            ]),

            new MenuSection('accounts', 'Accounts', 'heroicon-o-banknotes', self::MONEY, [
                new MenuTab('Accounts', [
                    Resources\Accounts\AccountResource::class,
                    Resources\FundSources\FundSourceResource::class,
                    Resources\TransactionLedgers\TransactionLedgerResource::class,
                ]),
                new MenuTab('Vouchers', [
                    Resources\Vouchers\VoucherResource::class,
                    Resources\FundTransfers\FundTransferResource::class,
                ]),
                new MenuTab('Expenses', [
                    Resources\Expenses\ExpenseResource::class,
                    Resources\ExpenseScans\ExpenseScanResource::class,
                    Resources\ExpenseCategories\ExpenseCategoryResource::class,
                ]),
            ]),

            new MenuSection('reports', 'Reports', 'heroicon-o-chart-bar', self::MONEY, [
                new MenuTab('Business', [Pages\Reports::class]),
                new MenuTab('Supplier', [Pages\SupplierReport::class, Pages\SupplierProductAccount::class]),
                new MenuTab('Chat & AI', [Pages\AiInboxReport::class, Pages\ConversationActivity::class, Pages\AiUsage::class]),
                new MenuTab('SMS cost', [Pages\SmsDashboard::class]),
                new MenuTab('Reseller sales report', [Pages\ResellerSalesReport::class], more: true),
            ]),

            new MenuSection('investors', 'Investors', 'heroicon-o-arrow-trending-up', self::MONEY, [
                new MenuTab('Projects', [
                    Resources\InvestmentProjects\InvestmentProjectResource::class,
                    Resources\ProjectSettlements\ProjectSettlementResource::class,
                    Resources\InvestmentRecords\InvestmentRecordResource::class,
                ]),
                new MenuTab('Investors', [
                    Resources\Investors\InvestorResource::class,
                    Resources\InvestorDrafts\InvestorDraftResource::class,
                    Resources\InvestorGroups\InvestorGroupResource::class,
                ]),
                new MenuTab('Requests', [Resources\InvestorRequests\InvestorRequestResource::class]),
                new MenuTab('Payouts', [Resources\PayoutBatches\PayoutBatchResource::class]),
                new MenuTab('Channel Partners', [Resources\ChannelPartners\ChannelPartnerResource::class], more: true),
                new MenuTab('Exchange Rates', [Resources\ExchangeRates\ExchangeRateResource::class], more: true),
            ]),

            new MenuSection('website', 'Website', 'heroicon-o-globe-alt', self::ONLINE, [
                new MenuTab('Offers', [Resources\Offers\OfferResource::class]),
                new MenuTab('Pages & banners', [
                    Resources\StorefrontPages\StorefrontPageResource::class,
                    Resources\StorefrontSlides\StorefrontSlideResource::class,
                    Resources\ProductCarousels\ProductCarouselResource::class,
                ]),
                new MenuTab('Content', [
                    Resources\StorefrontBlogPosts\StorefrontBlogPostResource::class,
                    Resources\StorefrontProjects\StorefrontProjectResource::class,
                    Resources\StorefrontTestimonials\StorefrontTestimonialResource::class,
                    Resources\StorefrontFaqs\StorefrontFaqResource::class,
                    Resources\StorefrontStats\StorefrontStatResource::class,
                    Resources\StorefrontCertifications\StorefrontCertificationResource::class,
                    Resources\StorefrontPartners\StorefrontPartnerResource::class,
                    Resources\StorefrontTeamMembers\StorefrontTeamMemberResource::class,
                    Resources\StorefrontCaseStudies\StorefrontCaseStudyResource::class,
                    Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource::class,
                ]),
                new MenuTab('Reviews & complaints', [
                    Resources\ProductReviews\ProductReviewResource::class,
                    Resources\StorefrontComplaints\StorefrontComplaintResource::class,
                    Resources\StorefrontBlogComments\StorefrontBlogCommentResource::class,
                    Resources\StorefrontPortalRequests\StorefrontPortalRequestResource::class,
                ]),
                new MenuTab('Checkout', [
                    Resources\StorefrontPayments\StorefrontPaymentResource::class,
                    Resources\StorefrontCheckoutAttempts\StorefrontCheckoutAttemptResource::class,
                    Resources\StorefrontCartRecords\StorefrontCartRecordResource::class,
                ]),
                new MenuTab('Site Theme', [Resources\StorefrontSettings\StorefrontSettingResource::class], more: true),
                new MenuTab('Payment Methods', [Resources\StorefrontPaymentMethods\StorefrontPaymentMethodResource::class], more: true),
                new MenuTab('Redirects', [Resources\StorefrontRedirects\StorefrontRedirectResource::class], more: true),
                new MenuTab('Media Hub', [
                    Resources\Media\MediaResource::class,
                    Resources\StorefrontMetaEvents\StorefrontMetaEventResource::class,
                ], more: true),
            ]),

            new MenuSection('marketing', 'Marketing', 'heroicon-o-megaphone', self::ONLINE, [
                new MenuTab('Ads', [Pages\MetaAdsDashboard::class, Pages\CreateMetaAdCampaign::class]),
                new MenuTab('AI images', [Pages\ImageGeneration::class, Pages\ImageLibrary::class, Pages\ImageGovernance::class]),
                new MenuTab('AI videos', [Pages\VideoGeneration::class, Pages\VideoLibrary::class, Pages\VideoGovernance::class]),
                new MenuTab('AI content', [Resources\AiContentDrafts\AiContentDraftResource::class]),
                new MenuTab('Ad assistant', [Pages\MetaAdsAiAssistant::class]),
                new MenuTab('Ad Accounts', [Resources\MetaAdAccounts\MetaAdAccountResource::class], more: true),
                new MenuTab('Events Manager', [Pages\MetaEventsManager::class], more: true),
                new MenuTab('Tool Menu', [Pages\ToolMenu::class], more: true),
            ]),

            new MenuSection('resellers', 'Resellers', 'heroicon-o-building-storefront', self::ONLINE, [
                new MenuTab('Resellers', [
                    Resources\Resellers\ResellerResource::class,
                    Resources\ResellerTeamApplications\ResellerTeamApplicationResource::class,
                ]),
                new MenuTab('Prices & levels', [
                    Resources\ResellerProductPrices\ResellerProductPriceResource::class,
                    Resources\ResellerVariationPrices\ResellerVariationPriceResource::class,
                    Resources\ResellerLevels\ResellerLevelResource::class,
                ]),
                new MenuTab('Money in and out', [
                    Resources\ResellerCommissions\ResellerCommissionResource::class,
                    Resources\ResellerPayoutRequests\ResellerPayoutRequestResource::class,
                    Resources\ResellerDeposits\ResellerDepositResource::class,
                    Resources\ResellerTeamCommissions\ResellerTeamCommissionResource::class,
                ]),
            ]),

            // The tabs of Settings are the cards of the Settings page.
            new MenuSection('settings', 'Settings', 'heroicon-o-adjustments-horizontal', null, [
                new MenuTab('Company', [
                    Resources\Companies\CompanyResource::class,
                    Pages\CompanySettings::class,
                    Pages\ProductSetup::class,
                    Resources\SharedDocuments\SharedDocumentResource::class,
                ], icon: 'heroicon-o-building-office-2'),
                new MenuTab('Users & security', [
                    Resources\Users\UserResource::class,
                    Pages\LoginSecuritySettings::class,
                    Resources\UserRoles\UserRoleResource::class,
                    Resources\AuditLogs\AuditLogResource::class,
                ], icon: 'heroicon-o-shield-check'),
                new MenuTab('Connections', [
                    Pages\Integrations::class,
                    Pages\CloudStorageSettings::class,
                    Pages\PushNotificationSettings::class,
                    Pages\OrderWhatsAppCard::class,
                    Pages\ImageProviderSettings::class,
                    Pages\VideoProviderSettings::class,
                    Pages\PromptEnhancerSettings::class,
                    Pages\ExpenseScanSettings::class,
                ], icon: 'heroicon-o-link'),
                new MenuTab('Chat & AI', [
                    Resources\ConversationChannels\ConversationChannelResource::class,
                    Pages\ConnectWhatsAppBusinessApp::class,
                    Pages\WhatsAppWebLogin::class,
                    Pages\AgentDesk::class,
                    Resources\KnowledgeDocuments\KnowledgeDocumentResource::class,
                    Resources\CompanyFaqs\CompanyFaqResource::class,
                    Resources\QuickReplies\QuickReplyResource::class,
                    Pages\SalesAutomation::class,
                    Pages\SupportChatSettings::class,
                    Pages\AiSetupChecklist::class,
                ], icon: 'heroicon-o-sparkles'),
                new MenuTab('Email', [
                    Pages\EmailInboxSettings::class,
                    Pages\EmailDelivery::class,
                    Pages\EmailTemplates::class,
                    Pages\AmazonSes::class,
                ], icon: 'heroicon-o-envelope'),
                new MenuTab('Delivery, resellers, investors', [
                    Resources\CourierProviders\CourierProviderResource::class,
                    Pages\CustomerRiskSettings::class,
                    Pages\ResellerSettings::class,
                    Pages\InvestorPortalSettings::class,
                    Pages\InvestorSheetSyncSettings::class,
                    Resources\AgreementTemplates\AgreementTemplateResource::class,
                ], icon: 'heroicon-o-truck'),
                new MenuTab('App & system', [
                    Pages\Backups::class,
                    Pages\R2Backups::class,
                    Pages\CoolifyDeploymentSettings::class,
                    Pages\AppVersions::class,
                    Resources\AndroidReleases\AndroidReleaseResource::class,
                    Resources\ImsWebReleases\ImsWebReleaseResource::class,
                    Pages\ReleaseNotes::class,
                    Pages\Logs::class,
                    Resources\SmsLogs\SmsLogResource::class,
                    Resources\EmailLogs\EmailLogResource::class,
                    Resources\DeploymentErrors\DeploymentErrorResource::class,
                    Resources\MobileCrashReports\MobileCrashReportResource::class,
                ], icon: 'heroicon-o-server-stack'),
                new MenuTab('Help', [
                    Pages\Documentation::class,
                    Resources\DocumentationArticles\DocumentationArticleResource::class,
                ], icon: 'heroicon-o-book-open'),
            ]),
        ];
    }

    public static function section(string $key): ?MenuSection
    {
        return collect(self::sections())->first(fn (MenuSection $section): bool => $section->key === $key);
    }

    /**
     * The section and tab a page or resource belongs to.
     *
     * @return array{0: MenuSection, 1: MenuTab}|null
     */
    public static function locate(?string $class): ?array
    {
        if ($class === null) {
            return null;
        }

        foreach (self::sections() as $section) {
            foreach ($section->tabs as $tab) {
                if (in_array($class, $tab->pages, true)) {
                    return [$section, $tab];
                }
            }
        }

        return null;
    }

    /**
     * The page being drawn right now: its resource for a resource page. Read from Livewire, not from the address, so it
     * is also right while the page updates itself.
     */
    public static function currentComponent(): ?string
    {
        $component = Livewire::current();

        return match (true) {
            $component instanceof ResourcePage => $component::getResource(),
            $component instanceof Page => $component::class,
            default => null,
        };
    }

    /** The section of the address being loaded (for the sidebar, which is not part of the page component). */
    public static function requestSectionKey(): ?string
    {
        $request = request();

        if (! $request->attributes->has(self::REQUEST_KEY)) {
            $key = $request->routeIs(Settings::getRouteName()) ? 'settings' : null;

            foreach (self::sections() as $section) {
                foreach ($section->tabs as $tab) {
                    foreach ($tab->pages as $class) {
                        if ($key === null && $request->routeIs(self::routePattern($class))) {
                            $key = $section->key;
                        }
                    }
                }
            }

            $request->attributes->set(self::REQUEST_KEY, $key);
        }

        return $request->attributes->get(self::REQUEST_KEY);
    }

    /** May this user open this page from the menu? */
    public static function isListed(string $class): bool
    {
        return self::once("listed:{$class}", function () use ($class): bool {
            if (! $class::shouldRegisterNavigation() || ! $class::canAccess()) {
                return false;
            }

            $cluster = $class::getCluster();

            // With IMS on, the investor pages are worked in the IMS office; only its domain settings stay here.
            if ($cluster === Investments::class && $class !== Pages\InvestorPortalSettings::class && self::imsCompany()) {
                return false;
            }

            return $cluster === null || self::clusterOpen($cluster);
        });
    }

    /** A cluster asks each of its pages whether it may be opened, so it is asked once. */
    private static function clusterOpen(string $cluster): bool
    {
        return self::once("cluster:{$cluster}", fn (): bool => $cluster::canAccess());
    }

    private static function imsCompany(): ?Company
    {
        return self::once('ims', fn (): ?Company => Investments::imsOfficeCompany());
    }

    /**
     * One request works each answer out once: the sidebar, the tabs, the phone sheet and the badges all ask again, and
     * an answer can cost database queries. Kept per person, company and language.
     */
    private static function once(string $key, Closure $answer): mixed
    {
        $request = request();
        $answers = $request->attributes->get(self::ANSWERS_KEY);

        if (! $answers instanceof ArrayObject) {
            $request->attributes->set(self::ANSWERS_KEY, $answers = new ArrayObject);
        }

        $context = app(CompanyContext::class);
        $key = implode('|', [auth()->id(), $context->isAllCompanies() ? 'all' : $context->id(), app()->getLocale(), Filament::getCurrentPanel()?->getId(), $key]);

        if (! $answers->offsetExists($key)) {
            $answers[$key] = $answer();
        }

        return $answers[$key];
    }

    /**
     * The tab's pages this user may open, each with its name, address and badge. A page that fails to answer is left out
     * and reported, the rest of the menu stays.
     *
     * @return array<class-string, NavigationItem>
     */
    public static function tabItems(MenuTab $tab): array
    {
        $items = [];

        foreach ($tab->pages as $class) {
            $item = self::once("item:{$class}", fn (): ?NavigationItem => ModuleGuard::run(
                'admin.menu.'.Str::kebab(class_basename($class)),
                fn (): ?NavigationItem => self::isListed($class) ? ($class::getNavigationItems()[0] ?? null) : null,
            ));

            if ($item !== null) {
                if ($class === Pages\InvestorPortalSettings::class && self::imsCompany()) {
                    $item->label(__('IMS domain settings'));
                }

                $items[$class] = $item;
            }
        }

        return $items;
    }

    /** @return array<class-string, NavigationItem> every page of the section this user may open */
    public static function sectionItems(MenuSection $section): array
    {
        $items = [];

        foreach ($section->tabs as $tab) {
            $items += self::tabItems($tab);
        }

        return $items;
    }

    /** Where a sidebar entry leads: the Settings page, or the section's first page this user may open. */
    public static function sectionUrl(MenuSection $section): ?string
    {
        if ($section->key === 'settings') {
            return self::clusterOpen(Settings::class) ? Settings::getUrl() : null;
        }

        foreach ($section->tabs as $tab) {
            foreach ($tab->pages as $class) {
                if (self::isListed($class)) {
                    return $class::getNavigationUrl();
                }
            }
        }

        return null;
    }

    /** The sidebar. */
    public static function navigation(NavigationBuilder $builder): NavigationBuilder
    {
        $ungrouped = [];
        $groups = [];

        foreach (self::sections() as $section) {
            $item = ModuleGuard::run("admin.menu.{$section->key}", fn (): ?NavigationItem => self::sectionNavigationItem($section));

            if ($item === null) {
                continue;
            }

            if ($section->key === 'home') {
                $ungrouped[] = $item;
            } else {
                $groups[$section->group ?? ''][] = $item;
            }
        }

        $builder->items($ungrouped);

        foreach ($groups as $label => $items) {
            $builder->group(NavigationGroup::make($label === '' ? null : __($label))->items($items)->collapsible(false));
        }

        return $builder;
    }

    protected static function sectionNavigationItem(MenuSection $section): ?NavigationItem
    {
        if ($section->key === 'investors' && self::imsCompany()) {
            return self::imsOfficeItem($section);
        }

        $items = self::sectionItems($section);

        if ($items === []) {
            return null;
        }

        $badge = 0;
        $color = null;

        foreach ($items as $item) {
            $value = $item->getBadge();

            if (is_numeric($value)) {
                $badge += (int) $value;

                if ($item->getBadgeColor($value) === 'danger') {
                    $color = 'danger';
                }
            }
        }

        return NavigationItem::make(__($section->label))
            ->icon($section->icon)
            ->url($section->key === 'settings' ? Settings::getUrl() : reset($items)->getUrl())
            ->badge($badge > 0 ? (string) $badge : null, color: $color)
            ->isActiveWhen(fn (): bool => self::requestSectionKey() === $section->key);
    }

    /** A company that runs IMS works with its investors in the IMS office: one link there (IMS-V2/PLAN.md Q2). */
    public static function imsOfficeItem(MenuSection $section): ?NavigationItem
    {
        $company = self::imsCompany();

        return $company && self::clusterOpen(Investments::class)
            ? NavigationItem::make(__('Investments (IMS office)'))
                ->icon($section->icon)
                ->url((string) $company->imsOfficeUrl(), shouldOpenInNewTab: true)
            : null;
    }

    /**
     * The tabs on top of a page: the section's tabs, and under them the pages of the open tab. A settings page shows
     * only the pages of its own card. Null when there is nothing to switch between.
     *
     * @param  array<string>  $scopes  the page's render hook scopes
     * @return array{tabs: list<array<string, mixed>>, more: list<array<string, mixed>>, pages: list<array<string, mixed>>, morePages: list<array<string, mixed>>}|null
     */
    public static function tabsFor(array $scopes): ?array
    {
        $component = null;
        $location = null;

        // A resource page carries its own class and its resource's; the resource is the one in the menu.
        foreach (array_reverse($scopes) as $scope) {
            if ($location = self::locate($scope)) {
                $component = $scope;

                break;
            }
        }

        if ($location === null) {
            return null;
        }

        [$section, $current] = $location;
        $component = self::OPENED_FROM[$component] ?? $component;

        $tabs = [];
        $more = [];

        if ($section->key !== 'settings') {
            foreach ($section->tabs as $tab) {
                $items = self::tabItems($tab);

                if ($items === []) {
                    continue;
                }

                if ($tab->more) {
                    foreach ($items as $class => $item) {
                        $more[] = self::link($item, $class === $component);
                    }

                    continue;
                }

                $tabs[] = [
                    ...self::link(reset($items), $tab === $current),
                    'label' => __($tab->label),
                    'badge' => self::badgeSum($items),
                ];
            }
        }

        $pages = [];

        if ($section->key === 'settings' || ! $current->more) {
            foreach (self::tabItems($current) as $class => $item) {
                $pages[] = self::link($item, $class === $component);
            }
        }

        if (count($pages) < 2) {
            $pages = [];
        }

        if (count($tabs) + count($more) < 2) {
            $tabs = $more = [];
        }

        if ($tabs === [] && $more === [] && $pages === []) {
            return null;
        }

        return [
            'tabs' => $tabs,
            'more' => $more,
            'pages' => array_slice($pages, 0, self::PAGES_IN_A_ROW),
            'morePages' => array_slice($pages, self::PAGES_IN_A_ROW),
        ];
    }

    /** @return array{label: string, url: string|null, active: bool, badge: string|null, badgeColor: mixed} */
    protected static function link(NavigationItem $item, bool $active): array
    {
        $badge = $item->getBadge();

        return [
            'label' => __($item->getLabel()),
            'url' => $item->getUrl(),
            'active' => $active,
            'badge' => filled($badge) ? (string) $badge : null,
            'badgeColor' => filled($badge) ? $item->getBadgeColor($badge) : null,
        ];
    }

    /** @param  array<NavigationItem>  $items */
    protected static function badgeSum(array $items): ?string
    {
        $sum = 0;

        foreach ($items as $item) {
            if (is_numeric($item->getBadge())) {
                $sum += (int) $item->getBadge();
            }
        }

        return $sum > 0 ? (string) $sum : null;
    }

    /**
     * Menu pages whose name, section or tab holds the words typed in a search box. Both the English and the Bangla
     * names match, whatever language the panel is in.
     *
     * @return Collection<int, array{title: string, url: string, details: string}>
     */
    public static function searchPages(string $query): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        $byName = [];
        $byPlace = [];

        foreach (self::sections() as $section) {
            foreach ($section->tabs as $tab) {
                $items = self::tabItems($tab);

                if (MailApp::isRequest()) {
                    $items = array_intersect_key($items, array_flip(MailApp::PAGES));
                }

                foreach ($items as $class => $item) {
                    $title = __($item->getLabel());
                    $place = __($section->label);

                    if (__($tab->label) !== $title && $tab->label !== $section->label) {
                        $place .= ' › '.__($tab->label);
                    }

                    $entry = ['title' => $title, 'url' => (string) $item->getUrl(), 'details' => $place];

                    if (Str::contains($title.' '.self::englishName($class), $query, ignoreCase: true)) {
                        $byName[] = $entry;
                    } elseif (Str::contains(implode(' ', [$place, $section->label, $tab->label]), $query, ignoreCase: true)) {
                        $byPlace[] = $entry;
                    }
                }
            }
        }

        $office = MailApp::isRequest() ? null : self::imsOfficeItem(self::section('investors'));

        if ($office && Str::contains($office->getLabel(), $query, ignoreCase: true)) {
            $byName[] = ['title' => $office->getLabel(), 'url' => (string) $office->getUrl(), 'details' => __('Investors')];
        }

        return collect([...$byName, ...$byPlace])->unique('url')->values();
    }

    protected static function englishName(string $class): string
    {
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            return $class::getNavigationLabel();
        } finally {
            app()->setLocale($locale);
        }
    }

    protected static function routePattern(string $class): string
    {
        return is_subclass_of($class, Resource::class)
            ? $class::getRouteBaseName(Filament::getPanel('admin')).'.*'
            : $class::getRouteName(Filament::getPanel('admin'));
    }
}
