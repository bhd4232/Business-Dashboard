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
use App\Support\CompanyMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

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
 * "Answers" (2026-12-13, owner: "6 of 6 open" was not true): a site that is
 * switched on is also asked over the internet whether it answers. `reachable`
 * is true / false (false too when it has no address), or null when the site is
 * switched off; the answer is kept for five minutes so the page stays fast.
 *
 * Logo (owner 2026-12-14): the website switch shows each company's own
 * logo, the one already kept in the ERP — Companies → the company →
 * "Branding and Contact" — so it is set once and stays. A company without
 * one there falls back to its storefront's logo (Storefront Settings), and
 * with neither the app shows the company's initials.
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
                    'logo_url' => self::logoUrl($company),
                    'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                    'sites' => array_map(fn (array $site): array => $site + ['reachable' => $this->reachable($site)], self::sitesOf($company)),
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
     * The company's logo as a full address the phone can fetch: the ERP's
     * company logo first, else the main storefront's logo, else null.
     */
    public static function logoUrl(Company $company): ?string
    {
        // A logo that cannot be resolved (wrong folder, no storage key, storage down)
        // only means "no logo": the app shows the initials, the page still opens.
        try {
            $url = filled($company->logo) ? CompanyMedia::filamentPublicUrl($company->logo, $company) : null;

            if (blank($url) && Schema::hasTable('storefront_settings')) {
                $site = StorefrontSetting::primaryFor((int) $company->getKey());

                if ($site && filled($site->logo)) {
                    $url = CompanyMedia::filamentPublicUrl($site->logo, $site);
                }
            }
        } catch (Throwable) {
            return null;
        }

        return filled($url) ? (string) $url : null;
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

    /** Whether a switched-on site answers over the internet (any answer below 500 counts); null when it cannot be asked. */
    protected function reachable(array $site): ?bool
    {
        $domain = trim((string) ($site['domain'] ?? ''));

        if (! $site['online']) {
            return null;
        }

        // Switched on but no address: nobody can open it, so it is not running.
        if ($domain === '') {
            return false;
        }

        $url = str_starts_with($domain, 'http') ? $domain : 'https://'.$domain;

        return Cache::remember('mobile-app:website-answers:'.sha1($url), now()->addMinutes(5), function () use ($url): bool {
            try {
                return Http::timeout(4)->connectTimeout(3)->withoutRedirecting()->get($url)->status() < 500;
            } catch (Throwable) {
                return false;
            }
        });
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
