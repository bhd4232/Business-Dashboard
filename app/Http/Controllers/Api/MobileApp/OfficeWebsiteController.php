<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * O21 Website (docs/mobile-app/WEBSITE-TILE-PLAN.md): whether each company's
 * websites are open, and today's website orders. Read only: switching a site
 * on or off stays in ERP → Site → Storefront Settings on the web.
 *
 * "Online" is exactly what the web already does, no new rule:
 * - Store (Blade storefront): ResolveCompanyFromDomain serves a host only for an
 *   active company whose `domain` is that host, so it is online when the company
 *   is active and has a domain.
 * - Next.js site: EnsureNextjsSiteEnabled answers 403 unless the company's
 *   Next.js settings row has "Enable Next.js site API" on
 *   (StorefrontSetting::nextjsSiteEnabled()).
 *
 * Who may open it: the same people who may open Storefront Settings on the web
 * (User::canManageSettings()). Orders come from ReportService: website orders are
 * the `storefront` and `offer` sources, as on the web dashboard.
 */
class OfficeWebsiteController extends Controller
{
    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected ReportService $reports,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->canManageSettings()) {
            return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
        }

        $companies = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $companies[] = $this->context->within($company, function () use ($company): array {
                $summary = $this->reports->dashboardSummary();
                $today = Order::query()
                    ->whereIn('source', [Order::SOURCE_STOREFRONT, Order::SOURCE_OFFER])
                    ->whereDate('order_date', now()->toDateString());

                return [
                    'company_id' => (int) $company->getKey(),
                    'company_name' => (string) $company->name,
                    'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                    'sites' => self::sitesOf($company),
                    'orders_today' => (int) (clone $today)->count(),
                    'orders_today_amount' => $this->decimal((clone $today)->sum('total_amount')),
                    'pending_orders' => (int) ($summary['storefront_pending_orders'] ?? 0),
                    'pending_amount' => $this->decimal($summary['storefront_pending_amount'] ?? 0),
                ];
            });
        }

        return response()->json(['ok' => true, 'companies' => $companies]);
    }

    /**
     * The websites of one company and whether each is open, read the way the
     * web serves them (see the class comment). A company with neither a domain
     * nor a Next.js row has no website: an empty list.
     *
     * @return list<array{type: string, domain: ?string, online: bool}>
     */
    public static function sitesOf(Company $company): array
    {
        $sites = [];

        if (filled($company->domain)) {
            $sites[] = ['type' => 'store', 'domain' => (string) $company->domain, 'online' => (bool) $company->is_active];
        }

        if (Schema::hasTable('storefront_settings')) {
            $nextjs = StorefrontSetting::nextjsFor((int) $company->getKey());

            if ($nextjs) {
                $sites[] = ['type' => 'nextjs', 'domain' => $nextjs->nextjs_site_domain ?: null, 'online' => $company->is_active && $nextjs->nextjsSiteEnabled()];
            }
        }

        return $sites;
    }

    /**
     * The home tile: true when any website of these companies is open, false
     * when they have websites but all are closed, null when none has a website.
     *
     * @param  iterable<Company>  $companies
     */
    public static function anyOnline(iterable $companies): ?bool
    {
        $seen = false;

        foreach ($companies as $company) {
            foreach (self::sitesOf($company) as $site) {
                if ($site['online']) {
                    return true;
                }
                $seen = true;
            }
        }

        return $seen ? false : null;
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
