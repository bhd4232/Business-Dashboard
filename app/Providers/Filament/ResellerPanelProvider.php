<?php

namespace App\Providers\Filament;

use App\Filament\Reseller\Pages\Auth\Apply;
use App\Filament\Reseller\Pages\Auth\ForgotPassword;
use App\Filament\Reseller\Pages\Auth\Login;
use App\Filament\Reseller\Pages\Auth\ResetPasswordByLink;
use App\Filament\Reseller\Pages\Coupons;
use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\Customers;
use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\EditOrder;
use App\Filament\Reseller\Pages\FraudChecker;
use App\Filament\Reseller\Pages\IncompleteOrders;
use App\Filament\Reseller\Pages\MyStore;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\PayoutAccounts;
use App\Filament\Reseller\Pages\Products;
use App\Filament\Reseller\Pages\Expenses;
use App\Filament\Reseller\Pages\ProfitReport;
use App\Filament\Reseller\Pages\Profile;
use App\Filament\Reseller\Pages\ReferralTeam;
use App\Filament\Reseller\Pages\Reviews;
use App\Filament\Reseller\Pages\Statement;
use App\Filament\Reseller\Pages\StockInsights;
use App\Filament\Reseller\Pages\StorePages;
use App\Filament\Reseller\Pages\Team;
use App\Filament\Reseller\Pages\Vouchers;
use App\Filament\Reseller\Pages\Withdrawals;
use App\Http\Controllers\Reseller\ResellerPortalGuideController;
use App\Http\Controllers\Reseller\ResellerJoinController;
use App\Http\Controllers\Reseller\ResellerPwaController;
use App\Http\Controllers\SupportChatController;
use App\Http\Middleware\ResolveCompanyFromResellerPortalDomain;
use App\Http\Middleware\RestrictPortalHosts;
use App\Http\Middleware\SetResellerPortalLocale;
use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\DynamicColorService;
use App\Services\ResellerOwnCourierService;
use App\Services\SupportChat\SupportSurface;
use App\Support\ModuleGuard;
use App\Support\ResellerPortalGuide;
use App\Support\ResellerStaffPreview;
use App\Support\SupportChatWidget;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The reseller portal (13_RESELLER_PORTAL_PLAN.md). Reachable at
 * "reseller.<company-domain>" or a company's own custom
 * reseller_portal_domain, both resolved by ResolveCompanyFromResellerPortalDomain
 * -- never by Filament's own ->domain(), which only matches one fixed host
 * and can't express "any company's domain, prefixed with reseller.". The
 * panel is path-scoped ("/portal") instead, on every host; RestrictPortalHosts
 * (registered here AND globally in bootstrap/app.php) is what actually keeps
 * it off the shop/admin hosts and keeps everything else off the portal host.
 */
class ResellerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('reseller')
            ->path('portal')
            ->authGuard('customer')
            ->login(Login::class)
            ->registration(Apply::class)
            // Reset by SMS code on one page (ForgotPassword). Filament's own
            // e-mailed link is not used; the signed "reset" route is the page
            // behind the link staff email from the admin (ResetPasswordByLink).
            ->passwordReset(ForgotPassword::class, ResetPasswordByLink::class)
            ->brandName(fn (): string => app(CompanySettingsService::class)->name($this->portalCompany()))
            ->brandLogo(fn (): ?string => app(CompanySettingsService::class)->logoUrl($this->portalCompany()))
            ->darkModeBrandLogo(fn (): ?string => app(CompanySettingsService::class)->darkLogoUrl(company: $this->portalCompany()))
            ->pages([
                Dashboard::class,
                CreateOrder::class,
                EditOrder::class,
                Orders::class,
                FraudChecker::class,
                Products::class,
                Earnings::class,
                Withdrawals::class,
                PayoutAccounts::class,
                Vouchers::class,
                Statement::class,
                ReferralTeam::class,
                MyStore::class,
                Profile::class,
                Customers::class,
                Reviews::class,
                IncompleteOrders::class,
                StockInsights::class,
                ProfitReport::class,
                Expenses::class,
                Coupons::class,
                StorePages::class,
                Team::class,
            ])
            ->homeUrl(Dashboard::class)
            // The bell: approval, a profit that became payable, a paid withdrawal, balance taken or given back
            // (ResellerNotificationService::sendInApp(), owner request 2026-12-17).
            ->databaseNotifications(isLazy: false)
            ->databaseNotificationsPolling('30s')
            // The portal as an installable app (owner request 2026-12-17): manifest, icons and service worker, asked for before sign-in.
            ->routes(function (): void {
                ResellerPwaController::routes();
                // A team leader's referral link: remembers who sent the visitor, then opens the application form.
                ResellerJoinController::routes();
            })
            // Support chat for signed-in resellers (19_SUPPORT_CHAT_PLAN.md); its own guide, numbers and chats.
            ->authenticatedRoutes(function (): void {
                SupportChatController::routes(SupportSurface::RESELLER);
                ResellerPortalGuideController::routes();
            })
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => $this->supportChat())
            // Installable as an app: the tags in every page's head and the script that registers the service worker and offers Install.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View|string => $this->pwaHead())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => $this->pwaScript())
            // The offer on the dashboard (steps in an ⓘ) and under the sign-in card.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View|string => $this->pwaCard(), scopes: Dashboard::class)
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View|string => $this->pwaLoginOffer())
            // The name at the top of the user menu opens the Profile page (owner request, 2026-10-10).
            ->userMenuItems([
                'profile' => fn (Action $action): Action => $action->url(fn (): string => Profile::getUrl()),
            ])
            // Bangla / English switch beside the user menu on every signed-in page (owner request, 2026-11-06).
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View|string => $this->languageToggle())
            // The reseller's deposit, beside the user menu on every page (owner rule, 2026-10-06).
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View|string => $this->depositBadge())
            // Large screens: the store's logo and name on top of the sidebar, the page name in the top bar (owner-approved design, 2026-11-06).
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View|string => $this->sidebarBrand())
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): View|string => $this->topbarTitle())
            // The video guide (owner request 2026-11-09): the player and the first-login welcome pop-up on every page,
            // and a Guide button in each page's header that plays that page's steps (Products draws its own header strip, so its button is in that page).
            // Staff signed in as this reseller ("Open portal as reseller"): a strip says so, with a way out.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): View|string => ResellerStaffPreview::isFor(Filament::auth()->user()) ? view('filament.reseller.staff-preview-banner') : '')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => $this->guideOverlay())
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('dashboard'), scopes: Dashboard::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('my-store'), scopes: MyStore::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('create-order'), scopes: CreateOrder::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('orders'), scopes: Orders::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('orders'), scopes: EditOrder::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('fraud'), scopes: FraudChecker::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('payout'), scopes: PayoutAccounts::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('profile'), scopes: Profile::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('earnings'), scopes: Earnings::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('earnings'), scopes: Statement::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('earnings'), scopes: Vouchers::class)
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (): View|string => $this->guideButton('withdrawals'), scopes: Withdrawals::class)
            // The tab bar at the bottom of a phone screen, for approved resellers only.
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): View|string => $this->bottomNav())
            // Bangla / English on the sign-in and application pages (the choice made on the landing page holds here).
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn (): View => view('filament.reseller.language-switch'))
            ->renderHook(PanelsRenderHook::AUTH_REGISTER_FORM_BEFORE, fn (): View => view('filament.reseller.language-switch'))
            ->renderHook(PanelsRenderHook::AUTH_PASSWORD_RESET_REQUEST_FORM_BEFORE, fn (): View => view('filament.reseller.language-switch'))
            ->renderHook(PanelsRenderHook::AUTH_PASSWORD_RESET_RESET_FORM_BEFORE, fn (): View => view('filament.reseller.language-switch'))
            // Under the sign-in card: "Want to be a reseller? Become a reseller".
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View|string => view('filament.reseller.login-register-link'))
            // "Read the rules first" above the application form, while the guide is on.
            ->renderHook(PanelsRenderHook::AUTH_REGISTER_FORM_BEFORE, fn (): View|string => $this->guideLink())
            // Anek Bangla, self-hosted: @font-face lives in the portal theme, so no font URL here.
            ->font('Anek Bangla', provider: LocalFontProvider::class)
            // The store's own colour (Storefront Settings > theme colour) instead of Filament's default amber.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => $this->brandColorStyle())
            ->viteTheme('resources/css/filament/reseller/theme.css')
            ->middleware([
                RestrictPortalHosts::class,
                ResolveCompanyFromResellerPortalDomain::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                SetResellerPortalLocale::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Livewire re-runs only "persistent" middleware on its own update
            // requests (every form submit and table action on the portal).
            // Without this the company is not resolved from the host there, so
            // an application would be saved to the default company and a
            // login could not find the reseller's company.
            ->persistentMiddleware([
                ResolveCompanyFromResellerPortalDomain::class,
                // After it: the language chosen on the landing page also holds for the portal's Livewire requests.
                SetResellerPortalLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /** Not for a turned-down applicant, who signs in only to read why and apply again (the status page has the store's contacts). */
    protected function supportChat(): View|string
    {
        $reseller = Filament::auth()->user();

        return $reseller instanceof Customer && $reseller->reseller_status === 'rejected'
            ? ''
            : SupportChatWidget::forPanel(SupportSurface::RESELLER);
    }

    protected function pwaHead(): View|string
    {
        return ModuleGuard::run('reseller-portal.pwa-head', fn (): View => view('reseller.partials.pwa-head', ['company' => $this->portalCompany()]), '');
    }

    protected function pwaScript(): View|string
    {
        return ModuleGuard::run('reseller-portal.pwa-script', fn (): View => view('reseller.partials.pwa-script'), '');
    }

    protected function pwaCard(): View|string
    {
        return ModuleGuard::run('reseller-portal.pwa-card', fn (): View => view('filament.reseller.pwa.card'), '');
    }

    protected function pwaLoginOffer(): View|string
    {
        return ModuleGuard::run('reseller-portal.pwa-login-offer', fn (): View => view('filament.reseller.pwa.login-install'), '');
    }

    protected function portalCompany(): ?Company
    {
        return app(CompanyContext::class)->company();
    }

    /**
     * The portal's primary colour shades as CSS variables, from the company's
     * storefront theme colour (the same colour its reseller stores wear). Kept
     * amber when the company has no storefront settings yet.
     */
    protected function brandColorStyle(): HtmlString
    {
        return ModuleGuard::run('reseller-portal.brand-colour', function (): HtmlString {
            $hex = $this->portalCompany()?->storefrontSetting?->normalizedThemeColor() ?? DynamicColorService::DEFAULT_COLOR;
            $declarations = implode('; ', app(DynamicColorService::class)->cssVariables($hex));

            return new HtmlString('<style>:root { '.e($declarations).'; }</style>');
        }, new HtmlString(''));
    }

    protected function guideLink(): View|string
    {
        if (! ($this->portalCompany()?->storefrontSetting?->reseller_guide_enabled ?? true)) {
            return '';
        }

        return view('filament.reseller.guide-link', ['url' => route('reseller.portal.guide')]);
    }

    /**
     * The phone-width tab bar (owner request 2026-10-15): Home, Products, a
     * raised "create order" button, Orders and Earnings. Hidden from the large
     * screens, where the sidebar shows everything, and from anyone who is not
     * an approved reseller (the login and apply pages, a pending application).
     */
    protected function bottomNav(): View|string
    {
        return ModuleGuard::run('reseller-portal.bottom-nav', function (): View|string {
            $reseller = Filament::auth()->user();

            if (! $reseller instanceof Customer || ! $reseller->isApprovedReseller()) {
                return '';
            }

            return view('filament.reseller.bottom-nav', ['items' => self::bottomNavItems()]);
        }, '');
    }

    /**
     * The five tabs of the phone tab bar. Public so the video guide's screens draw the same bar.
     *
     * @return list<array<string, mixed>>
     */
    public static function bottomNavItems(): array
    {
        return [
            ['key' => 'dashboard', 'label' => Dashboard::getNavigationLabel(), 'icon' => 'heroicon-o-home', 'url' => Dashboard::getUrl(), 'exact' => true, 'primary' => false],
            ['key' => 'products', 'label' => Products::getNavigationLabel(), 'icon' => 'heroicon-o-shopping-bag', 'url' => Products::getUrl(), 'exact' => false, 'primary' => false],
            ['key' => 'create-order', 'label' => __('Create order'), 'icon' => 'heroicon-o-plus', 'url' => CreateOrder::getUrl(), 'exact' => false, 'primary' => true],
            ['key' => 'orders', 'label' => Orders::getNavigationLabel(), 'icon' => 'heroicon-o-clipboard-document-list', 'url' => Orders::getUrl(), 'exact' => false, 'primary' => false],
            ['key' => 'earnings', 'label' => Earnings::getNavigationLabel(), 'icon' => 'heroicon-o-banknotes', 'url' => Earnings::getUrl(), 'exact' => false, 'primary' => false, 'also' => [Withdrawals::getUrl(), PayoutAccounts::getUrl(), Statement::getUrl(), Vouchers::getUrl()]],
        ];
    }

    /** Logo (or the store's initials) and name, shown above the menu on a large screen. */
    protected function sidebarBrand(): View|string
    {
        return ModuleGuard::run('reseller-portal.sidebar-brand', function (): View {
            $name = (string) app(CompanySettingsService::class)->name($this->portalCompany());
            $initials = mb_strtoupper(mb_substr(trim($name) !== '' ? trim($name) : 'R', 0, 2));

            return view('filament.reseller.shell-brand', [
                'name' => $name,
                'logo' => app(CompanySettingsService::class)->logoUrl($this->portalCompany()),
                'initials' => $initials,
            ]);
        }, '');
    }

    /** The name of the page being shown, for the top bar. */
    protected function topbarTitle(): View|string
    {
        return ModuleGuard::run('reseller-portal.topbar-title', function (): View|string {
            $page = request()->route()?->getActionName();

            if (! is_string($page) || ! is_subclass_of($page, Page::class)) {
                return '';
            }

            return view('filament.reseller.shell-title', ['title' => (string) $page::getNavigationLabel()]);
        }, '');
    }

    /** BN | EN in the top bar for everyone signed in, a pending applicant included. */
    protected function languageToggle(): View|string
    {
        return ModuleGuard::run('reseller-portal.language-toggle', fn (): View => view('filament.reseller.language-toggle'), '');
    }

    /** Only approved resellers have a deposit (overpaid own-courier advances, ResellerOwnCourierService). */
    protected function depositBadge(): View|string
    {
        $reseller = Filament::auth()->user();

        if (! $reseller instanceof Customer || ! $reseller->isApprovedReseller()) {
            return '';
        }

        return view('filament.reseller.deposit-badge', [
            'balance' => app(ResellerOwnCourierService::class)->depositBalance($reseller),
            'currency' => app(CompanyContext::class)->company()?->currency ?: 'BDT',
        ]);
    }

    /** The Guide button in a page header: approved resellers only (the guide describes the approved portal). */
    protected function guideButton(string $page): View|string
    {
        return ModuleGuard::run('reseller-portal.guide-button', function () use ($page): View|string {
            $reseller = Filament::auth()->user();

            return $reseller instanceof Customer && $reseller->isApprovedReseller()
                ? view('filament.reseller.guide.button', ['page' => $page])
                : '';
        }, '');
    }

    /** The video guide player, plus the welcome pop-up until the reseller has answered it once. */
    protected function guideOverlay(): View|string
    {
        return ModuleGuard::run('reseller-portal.guide-overlay', function (): View|string {
            $reseller = Filament::auth()->user();

            if (! $reseller instanceof Customer || ! $reseller->isApprovedReseller()) {
                return '';
            }

            return view('filament.reseller.guide.overlay', [
                'steps' => ResellerPortalGuide::steps(),
                'showWelcome' => $reseller->reseller_guide_seen_at === null,
                'name' => trim((string) strtok(trim((string) $reseller->name), ' ')) ?: __('Reseller'),
                'seenUrl' => route('filament.reseller.guide-seen'),
                'scenesUrl' => route('filament.reseller.guide-scenes'),
            ]);
        }, '');
    }
}
