<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Customer;

/**
 * The rules for a reseller's own domain (customers.reseller_custom_domain), in one place: the portal's My Store page
 * and the StorX panel both use them. Only while the company has "own domains" on (reseller_custom_domains_enabled).
 */
class ResellerOwnDomain
{
    /** What is wrong with $domain for $reseller, in the screen's language; null when it may be used. */
    public static function problem(string $domain, Customer $reseller): ?string
    {
        return match (true) {
            ! preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) => __('Enter a domain like myshop.com.'),
            Company::hostIsTakenByThePlatform($domain) => __('This domain cannot be used.'),
            Customer::withoutGlobalScopes()->where('reseller_custom_domain', $domain)->whereKeyNot($reseller->getKey())->exists() => __('This domain is already used by another store.'),
            default => null,
        };
    }

    /**
     * The StorX store whose verified own domain $host is: the company allows own domains, the reseller is approved and
     * has a StorX address. Null for anything else.
     */
    public static function storxStore(string $host): ?Customer
    {
        $domain = Company::normalizeDomain($host);

        if ($domain === null) {
            return null;
        }

        $reseller = Customer::withoutGlobalScopes()
            ->where('reseller_custom_domain', $domain)
            ->whereNotNull('reseller_custom_domain_verified_at')
            ->whereNotNull('storx_label')
            ->first();

        return $reseller && $reseller->hasLiveCustomDomain() && $reseller->isApprovedReseller() && $reseller->is_active ? $reseller : null;
    }

    /** Where the reseller points their own domain: the configured host (STORX_DOMAIN_TARGET), else their StorX address. */
    public static function target(Customer $reseller): ?string
    {
        $host = strtolower(trim((string) config('services.storx.domain_target')));

        return $host !== '' ? $host : (filled($reseller->storx_label) ? StorxStoreAddress::host($reseller->storx_label) : null);
    }

    /** The domain a StorX store is served on besides its StorX address, when it is live. */
    public static function liveFor(Customer $reseller): ?string
    {
        return $reseller->hasLiveCustomDomain() ? $reseller->reseller_custom_domain : null;
    }
}
