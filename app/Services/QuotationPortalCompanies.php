<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Which companies a staff member may open in the app's quotation portal
 * (Noor Solar quotations, owner 2026-12-26, docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §2):
 *
 * - the person needs "quotations.access";
 * - only active companies with the switch on (Companies → Quotation portal) count;
 * - a Super Admin opens every such company, everyone else only their own companies.
 */
class QuotationPortalCompanies
{
    /** @return Collection<int, Company> */
    public function for(User $user): Collection
    {
        if ($user->is_active === false || ! $user->hasPermission('quotations.access') || ! Schema::hasColumn('companies', 'quotation_portal_enabled')) {
            return collect();
        }

        $query = $user->isSuperAdmin()
            ? Company::query()->where('is_active', true)->where('quotation_portal_enabled', true)->orderBy('name')
            : $user->companies()->where('companies.is_active', true)->where('companies.quotation_portal_enabled', true)->orderBy('companies.name');

        return $query->get()->values();
    }

    public function find(User $user, int $companyId): ?Company
    {
        return $this->for($user)->first(fn (Company $company): bool => (int) $company->getKey() === $companyId);
    }
}
