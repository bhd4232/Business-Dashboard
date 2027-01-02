<?php

namespace App\Providers\Filament;

use App\Filament\Auth\AdminLogin;
use App\Filament\Clusters\Investments;
use App\Filament\Ims\Office\OfficeNavigation;
use App\Filament\Ims\Office\Pages\Home;
use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use App\Filament\Resources\ChannelPartners\ChannelPartnerResource;
use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\InvestmentRecords\InvestmentRecordResource;
use App\Filament\Resources\InvestorDrafts\InvestorDraftResource;
use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use App\Filament\Resources\InvestorRequests\InvestorRequestResource;
use App\Filament\Resources\Investors\InvestorResource;
use App\Filament\Resources\PayoutBatches\PayoutBatchResource;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use App\Http\Controllers\Admin\InvestmentDocumentDownloadController;
use App\Http\Controllers\Admin\InvestmentReportController;
use App\Http\Controllers\Admin\InvestorContractDownloadController;
use App\Http\Controllers\Admin\InvestorPortalOpenController;
use App\Http\Controllers\Ims\ImsOfficeFileController;
use App\Http\Controllers\Ims\ImsOfficeLocaleController;
use App\Http\Controllers\SupportChatController;
use App\Http\Middleware\ResolveCompanyFromImsDomain;
use App\Http\Middleware\ResolveImsOfficeCompany;
use App\Http\Middleware\RestrictPortalHosts;
use App\Http\Middleware\SetImsOfficeLocale;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\SupportChat\SupportSurface;
use App\Support\SupportChatWidget;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The IMS office (IMS-V2/ARCHITECTURE.md §4): staff run investors, KYC,
 * groups, settlements, payouts, capital returns, the feed and support at
 * "<IMS domain>/office". Same staff accounts as the ERP (guard "web"), but
 * the domain differs, so the sign-in is separate. Every company runs on the
 * one IMS domain (18_IMS_ALL_COMPANIES_PLAN.md): the domain is checked by
 * ResolveCompanyFromImsDomain, and the company is the one the signed-in
 * person chose in the top bar (ResolveImsOfficeCompany); RestrictPortalHosts
 * keeps /office off every other host.
 *
 * The ERP's investor resources are registered here unchanged (one code, two
 * panels); the office's own pages and resources live in app/Filament/Ims/Office.
 */
class ImsOfficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('office')
            ->path('office')
            ->authGuard('web')
            ->login(AdminLogin::class)
            // Optional authenticator-app step (audit SEC-13). On every staff panel,
            // so a user who switched it on cannot skip it through another panel.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: fn (): bool => (bool) config('security.staff_two_factor_required'))
            ->brandName(fn (): string => app(CompanySettingsService::class)->name($this->officeCompany()))
            ->brandLogo(fn (): ?string => app(CompanySettingsService::class)->logoUrl($this->officeCompany()))
            ->brandLogoHeight('2rem')
            ->colors(['primary' => Color::hex(InvestorPanelProvider::IMS_PRIMARY)])
            ->font('Hind Siliguri', provider: LocalFontProvider::class)
            // Light and dark mode; light until the person picks dark (the moon button in the top bar and on the sign-in page).
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->maxContentWidth(Width::Full)
            // The reference look (IMS-V2/DESIGN.md §6.1): the menu as pills in a round
            // top bar, the most used pages in an icon rail on the left.
            ->topNavigation()
            ->viteTheme('resources/css/filament/ims/theme.css')
            ->databaseNotifications(isLazy: false)
            ->homeUrl(fn (): string => Home::getUrl(panel: 'office'))
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => OfficeNavigation::build($builder))
            ->pages([
                Home::class,
                Investments::class,
                // Google Sheet sync (owner 2026-12-30): with IMS on, investors are worked here.
                \App\Filament\Pages\InvestorSheetSyncSettings::class,
            ])
            ->discoverPages(in: app_path('Filament/Ims/Office/Pages'), for: 'App\Filament\Ims\Office\Pages')
            ->resources([
                InvestorResource::class,
                InvestorDraftResource::class,
                ChannelPartnerResource::class,
                InvestorGroupResource::class,
                InvestmentProjectResource::class,
                InvestmentRecordResource::class,
                ProjectSettlementResource::class,
                PayoutBatchResource::class,
                InvestorRequestResource::class,
                AgreementTemplateResource::class,
                \App\Filament\Resources\SharedDocuments\SharedDocumentResource::class,
                ExchangeRateResource::class,
            ])
            ->discoverResources(in: app_path('Filament/Ims/Office/Resources'), for: 'App\Filament\Ims\Office\Resources')
            ->discoverWidgets(in: app_path('Filament/Ims/Office/Widgets'), for: 'App\Filament\Ims\Office\Widgets')
            ->routes(function (): void {
                Route::get('language/{locale}', ImsOfficeLocaleController::class)->whereIn('locale', SetImsOfficeLocale::LOCALES)->name('language');
            })
            // The ERP's investor downloads, on the IMS domain (App\Support\ImsPanelLinks).
            ->authenticatedRoutes(function (): void {
                Route::name('files.')->prefix('files')->group(function (): void {
                    Route::get('shared-documents/{document}/file', \App\Http\Controllers\Admin\SharedDocumentFileController::class)->whereNumber('document')->name('shared-documents.file');
                    Route::get('investment-documents/{document}/download', InvestmentDocumentDownloadController::class)->whereNumber('document')->name('investment-documents.download');
                    Route::get('investor-security-instruments/{instrument}/contract', InvestorContractDownloadController::class)->whereNumber('instrument')->name('investor-security-instruments.contract');
                    Route::get('settlement-payouts/{payout}/report', [InvestmentReportController::class, 'investorPayout'])->whereNumber('payout')->name('investments.reports.investor-payout');
                    Route::get('projects/{project}/profit-share', [InvestmentReportController::class, 'profitShare'])->whereNumber('project')->name('investments.reports.profit-share');
                    Route::get('projects/{project}/profit-share/investors/{investor}', [InvestmentReportController::class, 'profitShareInvestor'])->whereNumber(['project', 'investor'])->name('investments.reports.profit-share-investor');
                    Route::get('projects/{project}/register', [InvestmentReportController::class, 'projectRegister'])->whereNumber('project')->name('investments.reports.project-register');
                    Route::get('investor-portal/investors/{investor}/open', [InvestorPortalOpenController::class, 'investor'])->whereNumber('investor')->middleware('throttle:30,1')->name('investor-portal.open-investor');
                    Route::get('investor-portal/channel-partners/{partner}/open', [InvestorPortalOpenController::class, 'partner'])->whereNumber('partner')->middleware('throttle:30,1')->name('investor-portal.open-partner');
                    Route::get('kyc/{document}', [ImsOfficeFileController::class, 'kyc'])->whereNumber('document')->name('kyc');
                    Route::get('update-photos/{photo}', [ImsOfficeFileController::class, 'updatePhoto'])->whereNumber('photo')->name('update-photo');
                    Route::get('feed-images/{image}', [ImsOfficeFileController::class, 'feedImage'])->whereNumber('image')->name('feed-image');
                    Route::get('capital-returns/{return}/proof', [ImsOfficeFileController::class, 'capitalReturnProof'])->whereNumber('return')->name('capital-return-proof');
                    Route::get('project-reports/{report}/pdf', [ImsOfficeFileController::class, 'projectReport'])->whereNumber('report')->name('project-report');
                });
            })
            ->renderHook(
                \Filament\Tables\View\TablesRenderHook::TOOLBAR_START,
                fn (): View => view('filament.investors.list-toolbar', ['projects' => InvestorResource::projectFilterOptions(), 'groups' => InvestorResource::groupFilterOptions()]),
                scopes: \App\Filament\Resources\Investors\Pages\ListInvestors::class,
            )
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.ims.icon-rail', ['rail' => OfficeNavigation::rail()]))
            // Phones and tablets: the bottom tab bar with its sheets (DESIGN.md §6.2).
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.ims.office.mobile-nav'))
            // Support chat for IMS office staff (19_SUPPORT_CHAT_PLAN.md); its own guide, numbers and chats.
            ->authenticatedRoutes(fn () => SupportChatController::routes(SupportSurface::IMS_OFFICE))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View|string => SupportChatWidget::forPanel(SupportSurface::IMS_OFFICE))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): View => view('filament.ims.office.company-picker'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): View => view('filament.ims.office.language-switch'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): View => view('filament.ims.theme-toggle'))
            // Small phones: the language switch sits in the menu drawer instead of the top bar.
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.ims.office.language-switch', ['drawer' => true]))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): View => view('filament.ims.office.company-picker', ['drawer' => true]))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.ims.auth-hero', ['panel' => 'office']))
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn (): View => view('filament.ims.auth-tools', ['panel' => 'office']))
            ->middleware([
                RestrictPortalHosts::class,
                ResolveCompanyFromImsDomain::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                // Every company is on the one IMS domain: the signed-in person's chosen company (18_IMS_ALL_COMPANIES_PLAN.md §3.2).
                ResolveImsOfficeCompany::class,
                SetImsOfficeLocale::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Livewire's own update requests re-run only these; without them
            // the company would not be resolved on a form submit.
            ->persistentMiddleware([
                ResolveCompanyFromImsDomain::class,
                ResolveImsOfficeCompany::class,
                SetImsOfficeLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * The name and logo at the top follow the company the person picked in the top bar
     * (owner report 2026-10-23: another company showed the IMS domain's logo). The IMS
     * domain's own company is only the fallback, e.g. on the sign-in page.
     */
    protected function officeCompany(): ?Company
    {
        return app(CompanyContext::class)->company() ?? Company::forImsHost(request()->getHost());
    }
}
