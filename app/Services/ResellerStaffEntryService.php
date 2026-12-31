<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\User;
use App\Support\StorxStoreAddress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One-click "open the portal as this reseller" for staff who may edit customers (see App\Support\ResellerStaffPreview).
 * The dashboard and the portal are on different hosts and cannot share a session, so the dashboard issues a one-time
 * token (60 seconds, kept in the cache under its hash) and sends the browser to the portal host, which trades it for
 * a signed-in session. The token works once, only on the portal of the company it was issued for, and only while the
 * staff member is still active and allowed.
 *
 * A company on StorX (it has a live "Reseller panel (StorX)" key) gets the link on the StorX panel instead
 * (2026-12-31: the old portal's address now leads to storx.cc, so the old link landed signed out). The StorX server
 * trades the token through the API (POST /api/v1/reseller/staff-entry) for a panel login that carries the staff member.
 */
class ResellerStaffEntryService
{
    public const VALID_SECONDS = 60;

    protected const CACHE_PREFIX = 'reseller-portal-staff-entry:';

    public function __construct(protected AuditLogService $audit) {}

    /** Staff who may edit customers, for a reseller who can use the portal (pending or approved). */
    public function mayOpen(User $staff, ?Customer $reseller = null): bool
    {
        return (bool) $staff->is_active
            && $staff->canPerformModelAbility('update', Customer::class)
            && ($reseller === null || in_array($reseller->reseller_status, ['pending', 'approved'], true));
    }

    /** Portal address that signs the staff member in as the reseller, or null when the company has no portal address. */
    public function issue(Customer $reseller, User $staff): ?string
    {
        abort_unless($this->mayOpen($staff, $reseller), 403);

        $company = Company::query()->findOrFail($reseller->company_id);
        $host = $company->resellerPortalHost();

        if ($host === null) {
            return null;
        }

        $storx = $this->storxPanel($company);

        $token = Str::random(48);

        Cache::put(self::CACHE_PREFIX.hash('sha256', $token), [
            'reseller_id' => (int) $reseller->getKey(),
            'company_id' => (int) $company->getKey(),
            'staff_user_id' => (int) $staff->getKey(),
            'staff_name' => (string) $staff->name,
        ], now()->addSeconds(self::VALID_SECONDS));

        $this->audit->record('reseller.portal_staff_entry_issued', $reseller, null, ['staff_user_id' => $staff->getKey()]);

        return $storx !== null ? $storx.'/staff-entry/'.$token : request()->getScheme().'://'.$host.'/portal/staff-entry/'.$token;
    }

    /** The StorX panel's address ("https://app.storx.cc") when $company's resellers use StorX, else null. */
    public function storxPanel(Company $company): ?string
    {
        $onStorx = CompanyApiKey::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->getKey())
            ->where('scope', CompanyApiKey::SCOPE_RESELLER_PORTAL)
            ->whereNull('revoked_at')
            ->exists();

        if (! $onStorx) {
            return null;
        }

        $domain = StorxStoreAddress::domain();
        $scheme = $domain === 'localhost' || str_ends_with($domain, '.localhost') ? 'http' : 'https';

        return $scheme.'://app.'.$domain;
    }

    /**
     * Portal side: trades the token for the reseller and the staff member, or null when it was used, expired, belongs
     * to another company's portal, or the reseller or the staff member may no longer be used. Resolving uses it up.
     *
     * @return array{reseller: Customer, staff_user_id: int, staff_name: string}|null
     */
    public function redeem(string $token, Company $company): ?array
    {
        if ($token === '') {
            return null;
        }

        $entry = Cache::pull(self::CACHE_PREFIX.hash('sha256', $token));

        if (! is_array($entry) || (int) ($entry['company_id'] ?? 0) !== (int) $company->getKey()) {
            return null;
        }

        $staff = User::query()->find($entry['staff_user_id'] ?? 0);
        $reseller = Customer::withoutGlobalScopes()->where('company_id', $company->getKey())->find($entry['reseller_id'] ?? 0);

        if (! $staff || ! $reseller || ! $this->mayOpen($staff, $reseller) || ! $staff->canAccessCompany((int) $company->getKey())) {
            return null;
        }

        return ['reseller' => $reseller, 'staff_user_id' => (int) $staff->getKey(), 'staff_name' => (string) $staff->name];
    }
}
