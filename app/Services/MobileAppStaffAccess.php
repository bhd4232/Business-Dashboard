<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which staff accounts may sign in to the mobile app and what side they open
 * (docs/mobile-app/APP-VISION.md §1, ROLE-SPLIT.md):
 *
 * - Active ERP staff with at least one active company (and not Trade-Portal-only)
 *   may sign in to the office/staff side.
 * - Super Admins are owners (3D Executive Command Center by default).
 * - Other staff (Manager, Accountant, Sales Staff, Inventory Staff, custom roles)
 *   land on the Staff ERP home; staff with IMS access may also switch views.
 * - IMS office endpoints still enforce ImsOfficeCompanies / ims.office.access.
 * - A user whose role holds only Trade Portal permissions ("trade.*", e.g. the
 *   Trade Owner role) with "trade.access" and at least one Trade Portal company
 *   signs in to the Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md §2):
 *   they reach only /api/v1/app/office/trade/* (AuthenticateMobileApp), never
 *   the other office endpoints, so companiesFor() stays empty for them.
 */
class MobileAppStaffAccess
{
    /** What the sign-in payload's "portal" says: which side of the app opens. */
    public const PORTAL_OWNER = 'owner';

    public const PORTAL_STAFF = 'staff';

    public const PORTAL_MANAGER = 'manager';

    public function __construct(
        protected ImsOfficeCompanies $officeCompanies,
        protected TradePortalCompanies $tradeCompanies,
    ) {}

    /** @return Collection<int, Company> */
    public function companiesFor(User $user): Collection
    {
        if ($user->is_active === false || $user->isTradePortalOnly()) {
            return collect();
        }

        $erp = $user->isSuperAdmin()
            ? Company::query()->where('is_active', true)->orderBy('name')->get()
            : $user->companies()->where('companies.is_active', true)->orderBy('companies.name')->get();

        $ims = $this->officeCompanies->for($user);

        return $erp->merge($ims)->unique('id')->sortBy('name')->values();
    }

    public function canSignIn(User $user): bool
    {
        return $this->companiesFor($user)->isNotEmpty() || $this->isManager($user);
    }

    /**
     * A Trade-only user (User::isTradePortalOnly()) who may open the Trade
     * Portal in at least one company: they use the app's Manager portal.
     */
    public function isManager(User $user): bool
    {
        return $user->is_active !== false
            && $user->isTradePortalOnly()
            && $this->tradeCompanies->for($user)->isNotEmpty();
    }

    /** "manager", "owner" (Super Admin) or "staff". */
    public function portalFor(User $user): string
    {
        return match (true) {
            $this->isManager($user) => self::PORTAL_MANAGER,
            $this->isOwner($user) => self::PORTAL_OWNER,
            default => self::PORTAL_STAFF,
        };
    }

    /**
     * The companies the signed-in person works in: their Trade Portal
     * companies on the Manager portal, otherwise the office companies.
     *
     * @return Collection<int, Company>
     */
    public function signInCompaniesFor(User $user): Collection
    {
        return $this->isManager($user) ? $this->tradeCompanies->for($user) : $this->companiesFor($user);
    }

    public function hasImsAccess(User $user): bool
    {
        return $this->officeCompanies->for($user)->isNotEmpty();
    }

    public function isOwner(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /** @return list<string> */
    public function permissionsFor(User $user): array
    {
        return array_values(array_map('strval', $user->rolePermissions()));
    }
}
