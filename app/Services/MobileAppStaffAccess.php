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
 */
class MobileAppStaffAccess
{
    public function __construct(
        protected ImsOfficeCompanies $officeCompanies,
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
        return $this->companiesFor($user)->isNotEmpty();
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
