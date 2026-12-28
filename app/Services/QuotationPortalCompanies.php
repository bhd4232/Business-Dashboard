<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which companies a staff member opens in the app's quotations (owner 2026-12-27: "rule-based access"):
 *
 * - the person's own company access, the same as every other app page (MobileAppStaffAccess::companiesFor):
 *   one company → only that company, several → the quotation list offers a company picker;
 * - seeing quotations needs "quotations.access" (the Noor Solar staff portal) or "crm.view" (the web CRM);
 *   making and changing them "quotations.manage" or "crm.manage".
 *
 * Until 2026-12-27 a company also needed the "Quotation portal" switch; the owner dropped it for this one rule
 * (the companies.quotation_portal_enabled column stays, unused). Noor Solar comes first in the list.
 */
class QuotationPortalCompanies
{
    public function __construct(protected MobileAppStaffAccess $staffAccess) {}

    public static function canView(User $user): bool
    {
        return $user->hasPermission('quotations.access') || $user->hasPermission('crm.view');
    }

    public static function canManage(User $user): bool
    {
        return $user->hasPermission('quotations.manage') || $user->hasPermission('crm.manage');
    }

    /** @return Collection<int, Company> */
    public function for(User $user): Collection
    {
        if ($user->is_active === false || ! self::canView($user)) {
            return collect();
        }

        return $this->staffAccess->companiesFor($user)
            ->sortBy(fn (Company $c): string => (stripos((string) $c->name, 'noor solar') !== false ? '0' : '1').mb_strtolower((string) $c->name))
            ->values();
    }

    public function find(User $user, int $companyId): ?Company
    {
        return $this->for($user)->first(fn (Company $company): bool => (int) $company->getKey() === $companyId);
    }
}
