<?php

namespace App\Http\Controllers\Api\MobileApp\Concerns;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\TradePortalCompanies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one guard of every Manager-portal endpoint (/api/v1/app/office/trade/*,
 * docs/mobile-app/MANAGER-PORTAL-PLAN.md §4): the same "trade.*" permission as
 * the web Trade page, a company the person may open in the Trade Portal
 * (TradePortalCompanies), and the work done inside CompanyContext::within().
 */
trait OpensTradeCompany
{
    /**
     * Runs $read for the company with id $companyId; 403 without $permission (a list:
     * any one of them, as a web page that opens for either), 404 when the company is not
     * one of the person's Trade Portal companies.
     *
     * @param  string|list<string>  $permission
     * @param  callable(Company, User): Response  $read
     */
    protected function inTradeCompany(Request $request, int $companyId, string|array $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $allowed = collect((array) $permission)->contains(fn (string $one): bool => $user->hasPermission($one));

        if (! $user->hasPermission('trade.access') || ! $allowed) {
            return $this->tradeForbidden();
        }

        $company = app(TradePortalCompanies::class)->for($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->tradeNotFound();
        }

        return app(CompanyContext::class)->within($company, fn (): Response => $read($company, $user));
    }

    /**
     * The company a page opens when the app names none (company = 0): the
     * person's default company when it is one of their Trade companies,
     * else the first, as the web portal chooses (TradePortalCompanies::choose()).
     */
    protected function tradeCompanyId(Request $request): int
    {
        $asked = (int) $request->query('company', 0);

        if ($asked !== 0) {
            return $asked;
        }

        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $open = app(TradePortalCompanies::class)->for($user);
        $default = (int) ($user->defaultCompany()?->getKey() ?? 0);

        return (int) (($open->first(fn (Company $company): bool => (int) $company->getKey() === $default) ?? $open->first())?->getKey() ?? 0);
    }

    /** @return list<array{id: int, name: string}> */
    protected function tradeCompanyList(User $user): array
    {
        return app(TradePortalCompanies::class)->for($user)
            ->map(fn (Company $company): array => ['id' => (int) $company->getKey(), 'name' => (string) $company->name])
            ->values()
            ->all();
    }

    protected function tradeForbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function tradeNotFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }
}
