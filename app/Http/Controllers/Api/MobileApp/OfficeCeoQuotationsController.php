<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Quotations\CeoQuotationFigures;
use App\Models\Company;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\QuotationPortalCompanies;
use App\Support\LocalTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * CEO Quotations in the Executive Command Center
 * (docs/mobile-app/CEO-QUOTATIONS-PLAN.md): who got which quotation, how much,
 * which became a sale — one company at a time, read only. Making a quotation
 * goes through the staff quotation endpoints, never here.
 *
 * Who may open it (CEO-QUOTATIONS-PLAN.md §5):
 * - crm.view (the ERP's quotation permission, Gate::before): every company of
 *   MobileAppStaffAccess::companiesFor(), as on the web CRM → Quotations;
 * - else quotations.access (the Noor Solar staff portal): the person's own
 *   companies (QuotationPortalCompanies::for(), owner 2026-12-27: no switch).
 * Another company answers 404. "New quotation" (can.create) needs
 * quotations.manage or crm.manage in one of those companies, because the
 * quotation is made through the staff endpoints (QuotationService).
 */
class OfficeCeoQuotationsController extends Controller
{
    public const STATUS_FILTERS = ['all', 'waiting', 'accepted', 'won', 'lost'];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected CeoQuotationFigures $figures,
        protected QuotationPortalCompanies $portalCompanies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->canView($user)) {
            return $this->forbidden();
        }

        $companies = $this->companies($user);

        if ($companies->isEmpty()) {
            return $this->forbidden();
        }

        $company = $this->pickCompany($companies, (int) $request->query('company_id', 0));

        if (! $company) {
            return $this->notFound();
        }

        [$period, $from, $to] = $this->period($request);
        $status = in_array($request->query('status'), self::STATUS_FILTERS, true) ? (string) $request->query('status') : 'all';
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        return response()->json([
            'ok' => true,
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'open_count' => $this->figures->openCount($c),
                'can_create' => $this->canCreateIn($user, $c),
            ])->values()->all(),
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'status' => $status,
            'can' => $this->can($user, $company),
            ...$this->figures->summary($company, $from, $to, $status, $search),
        ]);
    }

    public function show(Request $request, int $company, int $quotation): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->canView($user)) {
            return $this->forbidden();
        }

        $open = $this->companies($user)->first(fn (Company $c): bool => (int) $c->getKey() === $company);

        if (! $open) {
            return $this->notFound();
        }

        return $this->context->within($open, function () use ($open, $quotation, $user): JsonResponse {
            $record = Quotation::query()->whereKey($quotation)->first();

            if (! $record) {
                return $this->notFound();
            }

            return response()->json([
                'ok' => true,
                'company_id' => (int) $open->getKey(),
                'company_name' => (string) $open->name,
                'currency' => strtoupper((string) ($open->currency ?: 'BDT')),
                'can' => $this->can($user, $open),
                ...$this->figures->detail($record),
            ]);
        });
    }

    /** The home card block, or null when the person may not see quotations. */
    public function homeBlock(User $user): ?array
    {
        if (! $this->canView($user)) {
            return null;
        }

        $companies = $this->companies($user);

        return $companies->isEmpty() ? null : $this->figures->homeBlock($companies);
    }

    protected function canView(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasPermission('crm.view') || $user->hasPermission('quotations.access');
    }

    /** @return Collection<int, Company> */
    protected function companies(User $user): Collection
    {
        $all = $this->staffAccess->companiesFor($user);

        if ($user->isSuperAdmin() || $user->hasPermission('crm.view')) {
            return $all;
        }

        $portal = $this->portalCompanies->for($user)->modelKeys();

        return $all->filter(fn (Company $c): bool => in_array($c->getKey(), $portal, true))->values();
    }

    /** "New quotation" goes through the staff quotation endpoints: quotations.manage, Quotation portal on. */
    protected function canCreateIn(User $user, Company $company): bool
    {
        return QuotationPortalCompanies::canManage($user)
            && $this->portalCompanies->find($user, (int) $company->getKey()) !== null;
    }

    /** @return array{view: bool, create: bool, orders: bool} */
    protected function can(User $user, Company $company): array
    {
        return [
            'view' => true,
            'create' => $this->canCreateIn($user, $company),
            'orders' => $user->isSuperAdmin() || $user->hasPermission('sales.view'),
        ];
    }

    /** @param  Collection<int, Company>  $companies */
    protected function pickCompany(Collection $companies, int $wanted): ?Company
    {
        if ($wanted <= 0) {
            return $companies->first();
        }

        return $companies->first(fn (Company $c): bool => (int) $c->getKey() === $wanted);
    }

    /**
     * Today / 7 days / this month (default) / a calendar range, in the app's
     * timezone, as on Reports.
     *
     * @return array{0: string, 1: CarbonInterface, 2: CarbonInterface}
     */
    protected function period(Request $request): array
    {
        $now = LocalTime::now();
        $wanted = (string) $request->query('period', 'month');

        if ($wanted === 'range') {
            try {
                $from = Carbon::createFromFormat('!Y-m-d', (string) $request->query('from'), LocalTime::zone());
                $to = Carbon::createFromFormat('!Y-m-d', (string) $request->query('to'), LocalTime::zone());
            } catch (\Throwable) {
                $from = $to = null;
            }

            if ($from && $to && ! $to->lt($from) && ! $from->gt($now) && $from->diffInDays($to) <= 366) {
                return ['range', $from->copy()->startOfDay(), ($to->gt($now) ? $now->copy() : $to->copy())->endOfDay()];
            }

            $wanted = 'month';
        }

        return match ($wanted) {
            'today' => ['today', $now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week' => ['week', $now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            default => ['month', $now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };
    }

    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        return $user;
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }
}
